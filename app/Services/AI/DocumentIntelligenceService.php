<?php

namespace App\Services\AI;

use App\Models\DocumentCategory;
use App\Models\Hospital;
use App\Models\SystemSetting;
use App\Services\Nepal\BikramSambatService;
use Illuminate\Support\Facades\Http;

final class DocumentIntelligenceService
{
    /**
     * Extract structured data, classify document, and recognize hospital from raw OCR text.
     * Never invents missing facts; leaves unconfident fields null and flags them.
     *
     * @return array{
     *     extracted_data: array<string, mixed>,
     *     field_confidences: array<string, float>,
     *     low_confidence_fields: list<string>,
     *     hospital_id: ?int,
     *     category_id: ?int,
     *     classification_confidence: float,
     *     extracted_date_text: ?string,
     *     normalized_ad_date: ?string,
     *     bs_date: ?string
     * }
     */
    public function analyze(?string $rawText, ?Hospital $knownHospital = null): array
    {
        $text = trim((string) $rawText);
        if ($text === '') {
            return $this->emptyResult($knownHospital);
        }

        $hospital = $knownHospital ?: $this->detectHospital($text);
        [$category, $classConfidence] = $this->classifyDocument($text);

        // Try Gemini structured extraction if API key is configured, otherwise deterministic extractor
        $geminiKey = SystemSetting::getValue('ocr.gemini_api_key') ?: config('services.gemini.key');
        if ($geminiKey) {
            $aiResult = $this->extractWithGemini($text, $geminiKey);
            if ($aiResult !== null) {
                return $this->mergeWithHospitalAndCategory($aiResult, $hospital, $category, $classConfidence);
            }
        }

        return $this->extractDeterministically($text, $hospital, $category, $classConfidence);
    }

    public function detectHospital(string $text): ?Hospital
    {
        $lower = mb_strtolower($text);
        $hospitals = Hospital::query()->where('is_active', true)->get();

        foreach ($hospitals as $hospital) {
            if (str_contains($lower, mb_strtolower($hospital->name))) {
                return $hospital;
            }
            if ($hospital->short_name && str_contains($lower, mb_strtolower($hospital->short_name))) {
                return $hospital;
            }
            $aliases = $hospital->ocr_profile['aliases'] ?? [];
            if (is_string($aliases)) {
                $aliases = array_map('trim', explode(',', $aliases));
            }
            foreach ((array) $aliases as $alias) {
                if ($alias !== '' && str_contains($lower, mb_strtolower((string) $alias))) {
                    return $hospital;
                }
            }
        }

        return null;
    }

    /**
     * @return array{0: ?DocumentCategory, 1: float}
     */
    public function classifyDocument(string $text): array
    {
        $lower = mb_strtolower($text);
        $categories = DocumentCategory::query()->where('is_active', true)->get();

        $bestCategory = null;
        $bestScore = 0.0;

        foreach ($categories as $category) {
            $hits = 0;
            $keywords = $category->keywords ?? [];
            foreach ($keywords as $kw) {
                if ($kw !== '' && str_contains($lower, mb_strtolower((string) $kw))) {
                    $hits++;
                }
            }

            if (str_contains($lower, mb_strtolower($category->name))) {
                $hits += 2;
            }

            if ($hits > 0) {
                $score = min(98.0, 55.0 + ($hits * 14.0));
                if ($score > $bestScore) {
                    $bestScore = $score;
                    $bestCategory = $category;
                }
            }
        }

        if (! $bestCategory) {
            $bestCategory = $categories->firstWhere('slug', 'other');
            $bestScore = 25.0;
        }

        return [$bestCategory, $bestScore];
    }

    /**
     * @return array<string, mixed>
     */
    private function extractDeterministically(
        string $text,
        ?Hospital $hospital,
        ?DocumentCategory $category,
        float $classConfidence
    ): array {
        $normalized = BikramSambatService::nepaliDigitsToEnglish($text);
        $confidences = [];
        $lowFields = [];

        $patientName = $this->matchFirst($normalized, [
            '/(?:Patient\s*Name|Name\s*of\s*Patient|बिरामीको\s*नाम)\s*[:\-]\s*([A-Za-z \.]{3,60})/iu',
            '/(?:Name)\s*[:\-]\s*([A-Za-z \.]{3,60})/iu',
        ]);
        $age = $this->matchFirst($normalized, ['/(?:Age|उमेर)\s*[:\-]\s*(\d{1,3})\s*(?:Y|Yrs|Years)?/iu']);
        $gender = $this->matchFirst($normalized, ['/(?:Sex|Gender|लिङ्ग)\s*[:\-]\s*(Male|Female|Other|M|F)/iu']);
        $phone = $this->matchFirst($normalized, ['/(?:Phone|Mob(?:ile)?|Contact|Tel)\s*[:\-]?\s*(\+?977[-\s]?\d{8,10}|9[78]\d{8})/i']);

        $regPattern = $hospital?->ocr_profile['reg_regex'] ?? null;
        $regPatterns = array_filter([
            is_string($regPattern) ? $regPattern : null,
            '/(?:Reg(?:istration)?\s*No\.?|Patient\s*ID|Hosp\.?\s*ID|MRN)\s*[:\-]\s*([A-Z0-9\-\/]{3,30})/i',
        ]);
        $regNo = $this->matchFirst($normalized, $regPatterns);

        $billPattern = $hospital?->ocr_profile['bill_regex'] ?? null;
        $billPatterns = array_filter([
            is_string($billPattern) ? $billPattern : null,
            '/(?:Bill\s*No\.?|Invoice\s*No\.?)\s*[:\-]\s*([A-Z0-9\-\/]{2,30})/i',
        ]);
        $billNo = $this->matchFirst($normalized, $billPatterns);
        $receiptNo = $this->matchFirst($normalized, ['/(?:Receipt\s*No\.?|Rec\.?\s*No\.?)\s*[:\-]\s*([A-Z0-9\-\/]{2,30})/i']);
        $reportNo = $this->matchFirst($normalized, ['/(?:Report\s*No\.?|Lab\s*No\.?|Sample\s*ID)\s*[:\-]\s*([A-Z0-9\-\/]{2,30})/i']);

        $dateText = $this->matchFirst($normalized, [
            '/(?:Date|Visit\s*Date|Bill\s*Date|Report\s*Date|मिति)\s*[:\-]\s*(\d{4}[-\/]\d{1,2}[-\/]\d{1,2}|\d{1,2}[-\/]\d{1,2}[-\/]\d{4})/iu',
        ]);
        [$adDate, $bsDate] = $this->parseDatePair($dateText);

        $totalAmount = $this->matchAmount($normalized, '/(?:Grand\s*Total|Net\s*Total|Total\s*Amount|Total|जम्मा)\s*[:\-]?\s*(?:NPR|Rs\.?|रु\.?)?\s*([\d,]+(?:\.\d{1,2})?)/iu');
        $subtotal = $this->matchAmount($normalized, '/(?:Sub\s*Total|Subtotal)\s*[:\-]?\s*(?:NPR|Rs\.?|रु\.?)?\s*([\d,]+(?:\.\d{1,2})?)/iu');
        $discount = $this->matchAmount($normalized, '/(?:Discount|छुट)\s*[:\-]?\s*(?:NPR|Rs\.?|रु\.?)?\s*([\d,]+(?:\.\d{1,2})?)/iu');
        $paidAmount = $this->matchAmount($normalized, '/(?:Paid|Amount\s*Paid|Received)\s*[:\-]?\s*(?:NPR|Rs\.?|रु\.?)?\s*([\d,]+(?:\.\d{1,2})?)/iu');

        $doctor = $this->matchFirst($normalized, ['/(?:Doctor|Consultant|Dr\.?|Referring\s*Dr\.?)\s*[:\-]\s*(Dr\.?\s*[A-Za-z\s\.]{3,50})/i']);
        $department = $this->matchFirst($normalized, ['/(?:Department|Dept\.?|विभाग)\s*[:\-]\s*([A-Za-z\s&]{3,50})/iu']);

        $data = [
            'patient' => [
                'full_name' => $patientName,
                'age' => $age ? (int) $age : null,
                'gender' => $this->normalizeGender($gender),
                'phone' => BikramSambatService::normalizeNepalPhone($phone),
                'registration_number' => $regNo,
            ],
            'hospital' => [
                'name' => $hospital?->name,
                'department' => $department,
                'doctor_name' => $doctor,
            ],
            'document' => [
                'category_slug' => $category?->slug,
                'bill_number' => $billNo,
                'receipt_number' => $receiptNo,
                'report_number' => $reportNo,
                'registration_number' => $regNo,
                'date_text' => $dateText,
            ],
            'financial' => [
                'total_amount' => $totalAmount,
                'subtotal' => $subtotal,
                'discount' => $discount,
                'amount_paid' => $paidAmount,
                'currency' => 'NPR',
            ],
            'medical' => [
                'test_name' => null,
                'diagnosis' => null,
                'referring_doctor' => $doctor,
            ],
        ];

        $fieldChecks = [
            'patient_name' => $patientName,
            'registration_number' => $regNo,
            'bill_number' => $billNo,
            'report_number' => $reportNo,
            'document_date' => $adDate,
            'total_amount' => $totalAmount,
            'hospital' => $hospital?->id,
        ];

        foreach ($fieldChecks as $field => $val) {
            $score = $val !== null ? 84.0 : 0.0;
            $confidences[$field] = $score;
            if ($score < 75.0) {
                $lowFields[] = $field;
            }
        }

        return [
            'extracted_data' => $data,
            'field_confidences' => $confidences,
            'low_confidence_fields' => $lowFields,
            'hospital_id' => $hospital?->id,
            'category_id' => $category?->id,
            'classification_confidence' => $classConfidence,
            'extracted_date_text' => $dateText,
            'normalized_ad_date' => $adDate,
            'bs_date' => $bsDate,
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function extractWithGemini(string $text, string $apiKey): ?array
    {
        $prompt = <<<PROMPT
Extract structured medical document fields from the OCR text below (from a hospital in Nepal).
Return ONLY valid JSON with keys: patient (full_name, age, gender, phone, registration_number), hospital (name, department, ward, doctor_name), document (bill_number, receipt_number, report_number, registration_number, date_text), financial (total_amount, subtotal, discount, tax, amount_paid, balance, payment_method, currency), medical (test_name, test_category, investigation_name, report_findings, diagnosis, prescription_details, referring_doctor, reporting_doctor).
Use null for any field not explicitly present in the text. Do NOT invent data.

OCR TEXT:
{$text}
PROMPT;

        try {
            $response = Http::timeout(30)->post(
                "https://generativelanguage.googleapis.com/v1beta/models/gemini-2.5-flash:generateContent?key={$apiKey}",
                [
                    'contents' => [['parts' => [['text' => $prompt]]]],
                    'generationConfig' => ['responseMimeType' => 'application/json'],
                ]
            );

            if ($response->failed()) {
                return null;
            }

            $jsonText = $response->json('candidates.0.content.parts.0.text');
            if (! is_string($jsonText)) {
                return null;
            }

            $decoded = json_decode($jsonText, true);

            return is_array($decoded) ? $decoded : null;
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * @param array<string, mixed> $aiData
     * @return array<string, mixed>
     */
    private function mergeWithHospitalAndCategory(
        array $aiData,
        ?Hospital $hospital,
        ?DocumentCategory $category,
        float $classConfidence
    ): array {
        $dateText = $aiData['document']['date_text'] ?? null;
        [$adDate, $bsDate] = $this->parseDatePair(is_string($dateText) ? $dateText : null);

        if (! $hospital && ! empty($aiData['hospital']['name'])) {
            $hospital = $this->detectHospital((string) $aiData['hospital']['name']);
        }

        $confidences = [
            'patient_name' => ! empty($aiData['patient']['full_name']) ? 90.0 : 0.0,
            'registration_number' => ! empty($aiData['document']['registration_number'] ?? $aiData['patient']['registration_number']) ? 88.0 : 0.0,
            'bill_number' => ! empty($aiData['document']['bill_number']) ? 88.0 : 0.0,
            'document_date' => $adDate ? 85.0 : 0.0,
            'total_amount' => isset($aiData['financial']['total_amount']) ? 90.0 : 0.0,
            'hospital' => $hospital ? 92.0 : 0.0,
        ];

        $lowFields = array_keys(array_filter($confidences, fn (float $score) => $score < 75.0));

        return [
            'extracted_data' => $aiData,
            'field_confidences' => $confidences,
            'low_confidence_fields' => $lowFields,
            'hospital_id' => $hospital?->id,
            'category_id' => $category?->id,
            'classification_confidence' => $classConfidence,
            'extracted_date_text' => is_string($dateText) ? $dateText : null,
            'normalized_ad_date' => $adDate,
            'bs_date' => $bsDate,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function emptyResult(?Hospital $hospital): array
    {
        return [
            'extracted_data' => [],
            'field_confidences' => [],
            'low_confidence_fields' => ['patient_name', 'hospital', 'document_date', 'total_amount'],
            'hospital_id' => $hospital?->id,
            'category_id' => null,
            'classification_confidence' => 0.0,
            'extracted_date_text' => null,
            'normalized_ad_date' => null,
            'bs_date' => null,
        ];
    }

    /**
     * @param array<int, string> $patterns
     */
    private function matchFirst(string $text, array $patterns): ?string
    {
        foreach ($patterns as $pattern) {
            if (@preg_match($pattern, $text, $m) && ! empty($m[1])) {
                return trim(preg_replace('/\s+/', ' ', $m[1]) ?? $m[1]);
            }
        }

        return null;
    }

    private function matchAmount(string $text, string $pattern): ?float
    {
        if (@preg_match($pattern, $text, $m) && ! empty($m[1])) {
            return (float) str_replace(',', '', $m[1]);
        }

        return null;
    }

    private function normalizeGender(?string $raw): ?string
    {
        if (! $raw) {
            return null;
        }

        return match (strtolower(trim($raw))) {
            'm', 'male' => 'male',
            'f', 'female' => 'female',
            'other' => 'other',
            default => null,
        };
    }

    /**
     * @return array{0: ?string, 1: ?string}
     */
    private function parseDatePair(?string $dateText): array
    {
        if (! $dateText) {
            return [null, null];
        }

        $clean = str_replace('/', '-', trim(BikramSambatService::nepaliDigitsToEnglish($dateText)));
        if (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})$/', $clean, $m)) {
            $year = (int) $m[1];
            if ($year >= 2070 && $year <= 2099) {
                $ad = BikramSambatService::bsToAd($clean);

                return [$ad?->format('Y-m-d'), sprintf('%04d-%02d-%02d', $year, (int) $m[2], (int) $m[3])];
            }

            return [$clean, BikramSambatService::adToBs($clean)];
        }

        try {
            $parsed = \Carbon\Carbon::parse($clean);

            return [$parsed->format('Y-m-d'), BikramSambatService::adToBs($parsed)];
        } catch (\Throwable) {
            return [null, null];
        }
    }
}
