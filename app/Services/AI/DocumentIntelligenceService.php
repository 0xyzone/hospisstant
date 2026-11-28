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

        $isBillingReceipt = (bool) preg_match('/\b(advance\s+receipt|receipt\s*no|invoice\s*no|invoice|sub\s*total|due\s*amount|paid\s*amount|grand\s*total|item\s*code|rate\s+qty\s+amount)\b/i', $text);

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

            if ($isBillingReceipt && $category->parent_group === 'billing') {
                $hits += 2;
                if ($category->slug === 'emergency-bill' && preg_match('/\bER\s+[A-Z]{2,}/', $text)) {
                    $hits += 2;
                }
                if ($category->slug === 'admission-bill' && preg_match('/\b(IP\s*No|IPD)\b/i', $text)) {
                    $hits += 2;
                }
            }

            if ($hits > 0) {
                $score = min(98.0, 55.0 + ($hits * 12.0));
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
            '/(?:^|\n)\s*Name\s*[:\-]\s*([A-Za-z \.]{3,60})/imu',
            '/\b\d{6,10}\s*[-–—]\s*([A-Z][A-Z \.]{3,50})\b/',
        ]);
        if ($patientName) {
            $patientName = trim((string) preg_replace('/\b(?:Age|Gender|Sex|IP\s*No|Hos\.?\s*No).*$/i', '', $patientName));
        }

        $age = null;
        $gender = null;
        if (preg_match('/(?:Age\s*\/\s*Gender|Age\s*\/\s*Sex)\s*[:\-]?\s*(\d{1,3})\s*(?:Y|Yrs|Years)?\s*[\/\-]\s*(Male|Female|Other|M|F)/i', $normalized, $ag)) {
            $age = (int) $ag[1];
            $gender = $this->normalizeGender($ag[2]);
        } else {
            $ageRaw = $this->matchFirst($normalized, ['/(?:Age|उमेर)\s*[:\-]\s*(\d{1,3})\s*(?:Y|Yrs|Years)?/iu']);
            $age = $ageRaw ? (int) $ageRaw : null;
            $gender = $this->normalizeGender($this->matchFirst($normalized, ['/(?:Sex|Gender|लिङ्ग)\s*[:\-]\s*(Male|Female|Other|M|F)/iu']));
        }

        $phone = $this->matchFirst($normalized, ['/(?:Phone|Mob(?:ile)?|Contact|Tel)\s*[:\-]?\s*(\+?977[-\s]?\d{8,10}|9[78]\d{8})/i']);

        $regPattern = $hospital?->ocr_profile['reg_regex'] ?? null;
        $regPatterns = array_filter([
            is_string($regPattern) ? $regPattern : null,
            '/(?:Hos\.?\s*No\.?|Reg(?:istration)?\s*No\.?|Patient\s*ID|Hosp\.?\s*ID|MRN|Username)\s*[:\-]\s*([A-Z0-9\-\/]{3,30})/i',
        ]);
        $regNo = $this->matchFirst($normalized, $regPatterns);
        $admissionNo = $this->matchFirst($normalized, ['/(?:IP\s*No\.?|Admission\s*No\.?|IPD\s*No\.?)\s*[:\-]\s*([A-Z0-9\-\/]{2,30})/i']);

        $billPattern = $hospital?->ocr_profile['bill_regex'] ?? null;
        $billPatterns = array_filter([
            is_string($billPattern) ? $billPattern : null,
            '/(?:Bill\s*No\.?|Invoice\s*No\.?|Inv\.?\s*No\.?)\s*[:\-]\s*([A-Z0-9\-\/]{2,30})/i',
        ]);
        $billNo = $this->matchFirst($normalized, $billPatterns);
        $receiptNo = $this->matchFirst($normalized, ['/(?:Receipt\s*No\.?|Rec\.?\s*No\.?)\s*[:\-]\s*([A-Z0-9\-\/]{2,30})/i']);
        $reportNo = $this->matchFirst($normalized, [
            '/(?:Report\s*No\.?|Lab\s*No\.?|Sample\s*ID)\s*[:\-]?\s*([A-Z0-9\-\/]{2,30})/i',
        ]);

        // Extract AD or BS date cleanly even when followed by "-19:52:56" or "AD" / "BS"
        $dateText = $this->matchFirst($normalized, [
            '/(\d{4}[-\/]\d{1,2}[-\/]\d{1,2})\s*AD/i',
            '/(?:Inv\.?\s*Date|Rec\.?\s*Date|Visit\s*Date|Bill\s*Date|Report\s*Date|Date|मिति)\s*[:\-]?\s*(\d{4}[-\/]\d{1,2}[-\/]\d{1,2})/iu',
            '/(\d{4}[-\/]\d{1,2}[-\/]\d{1,2})/',
        ]);
        [$adDate, $bsDate] = $this->parseDatePair($dateText);

        $totalAmount = $this->matchAmount($normalized, '/(?:Grand\s*Total|Net\s*Total|Total\s*Amount|\bTOTAL\b|जम्मा)\s*[:\-]?\s*(?:NPR|Rs\.?|रु\.?)?\s*([\d,]+(?:\.\d{1,2})?)/iu');
        $subtotal = $this->matchAmount($normalized, '/(?:Sub\s*Total|Subtotal)\s*[:\-]?\s*(?:NPR|Rs\.?|रु\.?)?\s*([\d,]+(?:\.\d{1,2})?)/iu');
        $discount = $this->matchAmount($normalized, '/(?:Discount|छुट)\s*[:\-]?\s*(?:NPR|Rs\.?|रु\.?)?\s*([\d,]+(?:\.\d{1,2})?)/iu');
        $paidAmount = $this->matchAmount($normalized, '/(?:Paid\s*Amount|Amount\s*Paid|Paid|Received)\s*[:\-]?\s*(?:NPR|Rs\.?|रु\.?)?\s*([\d,]+(?:\.\d{1,2})?)/iu');
        $dueAmount = $this->matchAmount($normalized, '/(?:Due\s*Amount|Balance)\s*[:\-]?\s*(?:NPR|Rs\.?|रु\.?)?\s*([\d,]+(?:\.\d{1,2})?)/iu');

        if ($totalAmount === null && $subtotal !== null) {
            $totalAmount = $subtotal;
        }

        $doctor = $this->matchFirst($normalized, ['/(?:Doctor|Consultant|Dr\.?|Referring\s*Dr\.?)\s*[:\-]\s*(Dr\.?\s*[A-Za-z \.]{3,50})/i']);
        $department = $this->matchFirst($normalized, ['/(?:Department|Dept\.?|विभाग)\s*[:\-]\s*([A-Za-z &]{3,50})/iu']);

        $data = [
            'patient' => [
                'full_name' => $patientName,
                'age' => $age,
                'gender' => $gender,
                'phone' => BikramSambatService::normalizeNepalPhone($phone),
                'registration_number' => $regNo,
                'admission_number' => $admissionNo,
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
                'balance' => $dueAmount,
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
            'bill_number' => $billNo ?: $receiptNo,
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
            $response = Http::connectTimeout(10)
                ->timeout(30)
                ->withOptions([
                    'curl' => [
                        CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4,
                    ],
                ])
                ->post(
                    "https://generativelanguage.googleapis.com/v1beta/models/gemini-3.8-flash:generateContent?key={$apiKey}",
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
            'o', 'other' => 'other',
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
