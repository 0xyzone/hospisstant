<?php

namespace App\Services\Lab;

use App\Models\Document;
use App\Models\DocumentCategory;
use App\Models\DocumentFile;
use App\Models\DocumentOcrResult;
use App\Models\Hospital;
use App\Models\PatientIdentifier;
use App\Services\AI\DocumentIntelligenceService;
use App\Services\AuditService;
use App\Services\Document\DocumentRelationshipService;
use App\Services\Nepal\BikramSambatService;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

final class LabReportFetcherService
{
    public function __construct(
        private DocumentIntelligenceService $intelligence,
        private DocumentRelationshipService $relationships,
    ) {}

    public function buildUrl(Hospital $hospital, string $hosNo, string $labNo, ?string $bsYear = null): ?string
    {
        $portal = $hospital->ocr_profile['lab_portal'] ?? null;
        if (! is_array($portal) || empty($portal['base_url']) || empty($portal['hospital_id'])) {
            return null;
        }

        $template = $portal['url_template'] ?? '{base_url}/user/getreport/{hospital_id}/{hos_no}/{bs_year}-N{lab_no}';
        $year = $bsYear ?: substr((string) BikramSambatService::adToBs(now()), 0, 4);

        return strtr($template, [
            '{base_url}' => rtrim((string) $portal['base_url'], '/'),
            '{hospital_id}' => (string) $portal['hospital_id'],
            '{hos_no}' => trim($hosNo),
            '{bs_year}' => trim($year),
            '{lab_no}' => ltrim(trim($labNo), 'Nn'),
        ]);
    }

    public function fetchAndCreateDocument(
        Hospital $hospital,
        string $hosNo,
        string $labNo,
        ?string $bsYear = null,
        ?int $patientId = null,
        ?int $encounterId = null,
        ?int $userId = null,
    ): Document {
        $url = $this->buildUrl($hospital, $hosNo, $labNo, $bsYear);
        if (! $url) {
            throw new \RuntimeException("{$hospital->name} does not have a lab portal profile configured.");
        }

        $response = Http::timeout(25)->get($url);
        if ($response->failed()) {
            throw new \RuntimeException("Lab portal returned HTTP {$response->status()} for {$url}.");
        }

        $body = $response->body();
        $plainText = trim(preg_replace('/\s+/', ' ', strip_tags($body)) ?? '');

        if ($plainText === '' || strlen($plainText) < 40) {
            throw new \RuntimeException('No lab report data was found for the given Hospital No and Lab No.');
        }

        // Resolve patient from Hospital No identifier if not explicitly selected
        if (! $patientId) {
            $patientId = PatientIdentifier::query()
                ->where('hospital_id', $hospital->id)
                ->where('identifier_value', trim($hosNo))
                ->value('patient_id');
        }

        $categoryId = DocumentCategory::query()->where('slug', 'laboratory-report')->value('id');
        [$detectedCategory, $classConfidence] = $this->intelligence->classifyDocument($plainText);
        if ($detectedCategory && $detectedCategory->slug !== 'other') {
            $categoryId = $detectedCategory->id;
        }

        $year = $bsYear ?: substr((string) BikramSambatService::adToBs(now()), 0, 4);
        $cleanLabNo = ltrim(trim($labNo), 'Nn');

        $document = Document::create([
            'patient_id' => $patientId,
            'hospital_id' => $hospital->id,
            'encounter_id' => $encounterId,
            'document_category_id' => $categoryId,
            'title' => "{$hospital->short_name} Lab Report (#{$year}-N{$cleanLabNo})",
            'document_date' => now()->format('Y-m-d'),
            'document_date_bs' => BikramSambatService::adToBs(now()),
            'report_number' => "{$year}-N{$cleanLabNo}",
            'registration_number' => trim($hosNo),
            'processing_status' => 'awaiting_verification',
            'verification_status' => 'unverified',
            'classification_confidence' => $classConfidence,
            'source_type' => 'lab_portal',
            'notes' => "Fetched via barcode from {$url}",
            'uploaded_by' => $userId,
        ]);

        // Store fetched HTML privately as original
        $disk = 'private';
        $path = "documents/{$document->ulid}/original/lab_report_{$cleanLabNo}_" . Str::random(6) . '.html';
        Storage::disk($disk)->put($path, $body);

        DocumentFile::create([
            'document_id' => $document->id,
            'version_type' => 'original',
            'disk' => $disk,
            'file_path' => $path,
            'original_filename' => "lab_report_{$year}-N{$cleanLabNo}.html",
            'mime_type' => 'text/html',
            'file_size' => strlen($body),
            'sha256_hash' => hash('sha256', $body),
            'processing_metadata' => ['source_url' => $url, 'lab_no' => $cleanLabNo, 'hos_no' => trim($hosNo)],
            'is_current' => true,
            'created_by' => $userId,
        ]);

        DocumentOcrResult::create([
            'document_id' => $document->id,
            'provider' => 'merodoctor_portal',
            'raw_text' => $plainText,
            'language_detected' => 'en',
            'overall_confidence' => 100.0,
            'status' => 'completed',
            'processed_at' => now(),
        ]);

        // Suggest encounter & document relationships if patient is known
        if ($document->patient_id) {
            $encounters = $this->relationships->suggestEncounters($document);
            if (! $document->encounter_id && $encounters->isNotEmpty() && $encounters->first()['score'] >= 60.0) {
                $document->update(['encounter_id' => $encounters->first()['encounter']->id]);
            }
            $this->relationships->suggestDocumentRelationships($document->fresh());
        }

        AuditService::log('document.fetched_from_portal', $document, null, [
            'url' => $url,
            'hos_no' => trim($hosNo),
            'lab_no' => $cleanLabNo,
        ]);

        return $document;
    }
}
