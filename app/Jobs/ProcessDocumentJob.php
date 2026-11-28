<?php

namespace App\Jobs;

use App\Models\Document;
use App\Models\DocumentExtraction;
use App\Models\DocumentOcrResult;
use App\Models\DocumentProcessingJob;
use App\Models\DocumentProcessingLog;
use App\Services\AI\DocumentIntelligenceService;
use App\Services\Document\DocumentRelationshipService;
use App\Services\Document\ImageProcessingService;
use App\Services\OCR\OcrManager;
use App\Services\OCR\OcrResultData;
use App\Services\PatientMatchingService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;

class ProcessDocumentJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 120;

    /**
     * @param array<string, mixed> $imageOptions
     */
    public function __construct(
        public int $documentId,
        public array $imageOptions = [],
        public ?string $preferredOcrProvider = null,
        public ?string $clientOcrText = null,
    ) {}

    public function handle(
        ImageProcessingService $imageService,
        OcrManager $ocrManager,
        DocumentIntelligenceService $intelligence,
        PatientMatchingService $patientMatcher,
        DocumentRelationshipService $relationshipService,
    ): void {
        $document = Document::with(['originalFile', 'hospital'])->find($this->documentId);
        if (! $document) {
            return;
        }

        $jobRecord = DocumentProcessingJob::create([
            'document_id' => $document->id,
            'job_type' => 'full_pipeline',
            'status' => 'running',
            'attempts' => 1,
            'started_at' => now(),
        ]);

        $document->update(['processing_status' => 'processing']);

        try {
            $originalFile = $document->originalFile;
            if (! $originalFile) {
                throw new \RuntimeException('Original document file not found.');
            }

            // Step 1: Image enhancement (never modifies original)
            $this->log($document->id, $jobRecord->id, 'image_enhance', 'info', 'Generating processed, print-ready, and thumbnail versions.');
            $versions = $imageService->processImage($document, $originalFile, $this->imageOptions, $document->uploaded_by);
            $ocrTargetFile = $versions['processed'] ?? $originalFile;

            // Step 2: OCR Recognition
            $provider = $ocrManager->resolve($this->preferredOcrProvider);
            $this->log($document->id, $jobRecord->id, 'ocr', 'info', "Running OCR using provider: {$provider->getName()}");

            $absolutePath = Storage::disk($ocrTargetFile->disk)->path($ocrTargetFile->file_path);
            $ocrData = $provider->recognize($absolutePath);

            if ($ocrData->provider === 'manual' && filled($this->clientOcrText)) {
                $ocrData = new OcrResultData(
                    provider: 'tesseract_js',
                    rawText: trim((string) $this->clientOcrText),
                    confidence: 78.0,
                    languageDetected: 'en',
                    rawPayload: null,
                    status: 'completed',
                );
            }

            $ocrResult = DocumentOcrResult::create([
                'document_id' => $document->id,
                'provider' => $ocrData->provider,
                'raw_text' => $ocrData->rawText,
                'raw_payload' => $ocrData->rawPayload,
                'language_detected' => $ocrData->languageDetected,
                'overall_confidence' => $ocrData->confidence,
                'status' => $ocrData->status,
                'error_message' => $ocrData->errorMessage,
                'processed_at' => now(),
            ]);

            // Step 3: Structured AI / Deterministic Extraction & Classification
            $this->log($document->id, $jobRecord->id, 'ai_extract', 'info', 'Extracting structured fields and classifying document.');
            $analysis = $intelligence->analyze($ocrData->rawText, $document->hospital);

            // Step 4: Patient Matching Candidates
            $extractedPatient = $analysis['extracted_data']['patient'] ?? [];
            $patientCandidates = $patientMatcher->findCandidates(
                name: $extractedPatient['full_name'] ?? null,
                phone: $extractedPatient['phone'] ?? null,
                hospitalRegNo: $extractedPatient['registration_number'] ?? null,
                hospitalId: $analysis['hospital_id'] ?? $document->hospital_id,
            );

            $suggestedPatientId = $document->patient_id ?? ($patientCandidates->first()['patient']->id ?? null);

            // Step 5: Update document suggestions (never auto-verify!)
            $docUpdates = [
                'processing_status' => 'awaiting_verification',
                'classification_confidence' => $analysis['classification_confidence'],
            ];

            if (! $document->hospital_id && $analysis['hospital_id']) {
                $docUpdates['hospital_id'] = $analysis['hospital_id'];
            }
            if (! $document->document_category_id && $analysis['category_id']) {
                $docUpdates['document_category_id'] = $analysis['category_id'];
            }
            if (! $document->document_date && $analysis['normalized_ad_date']) {
                $docUpdates['document_date'] = $analysis['normalized_ad_date'];
                $docUpdates['document_date_bs'] = $analysis['bs_date'];
                $docUpdates['extracted_date_text'] = $analysis['extracted_date_text'];
            }
            foreach (['bill_number', 'receipt_number', 'report_number', 'registration_number'] as $numField) {
                $val = $analysis['extracted_data']['document'][$numField] ?? null;
                if (empty($document->{$numField}) && ! empty($val)) {
                    $docUpdates[$numField] = $val;
                }
            }
            if ($document->total_amount === null && isset($analysis['extracted_data']['financial']['total_amount'])) {
                $docUpdates['total_amount'] = $analysis['extracted_data']['financial']['total_amount'];
            }

            $document->update($docUpdates);

            // Step 6: Encounter & Document Relationship Suggestions
            $document->refresh();
            $encounterCandidates = $relationshipService->suggestEncounters($document);
            $suggestedEncounterId = $document->encounter_id ?? ($encounterCandidates->first()['encounter']->id ?? null);

            DocumentExtraction::create([
                'document_id' => $document->id,
                'ocr_result_id' => $ocrResult->id,
                'extracted_data' => $analysis['extracted_data'],
                'field_confidences' => $analysis['field_confidences'],
                'low_confidence_fields' => $analysis['low_confidence_fields'],
                'suggested_category_id' => $analysis['category_id'],
                'suggested_patient_id' => $suggestedPatientId,
                'suggested_hospital_id' => $analysis['hospital_id'],
                'suggested_encounter_id' => $suggestedEncounterId,
                'patient_match_candidates' => $patientCandidates->map(fn ($c): array => [
                    'patient_id' => $c['patient']->id,
                    'patient_code' => $c['patient']->patient_code,
                    'full_name' => $c['patient']->full_name,
                    'phone' => $c['patient']->phone,
                    'score' => $c['score'],
                    'reasons' => $c['reasons'],
                ])->all(),
                'encounter_match_candidates' => $encounterCandidates->map(fn ($c): array => [
                    'encounter_id' => $c['encounter']->id,
                    'encounter_code' => $c['encounter']->encounter_code,
                    'hospital_name' => $c['encounter']->hospital?->name,
                    'visit_date' => $c['encounter']->visit_date?->format('Y-m-d'),
                    'score' => $c['score'],
                    'reasons' => $c['reasons'],
                ])->all(),
                'is_confirmed' => false,
            ]);

            $relationshipService->suggestDocumentRelationships($document);

            $jobRecord->update([
                'status' => 'completed',
                'completed_at' => now(),
            ]);

            $this->log($document->id, $jobRecord->id, 'completed', 'info', 'Document pipeline completed and awaiting user verification.');
        } catch (\Throwable $e) {
            $jobRecord->update([
                'status' => 'failed',
                'completed_at' => now(),
                'error_message' => $e->getMessage(),
            ]);

            $document->update(['processing_status' => 'failed']);
            $this->log($document->id, $jobRecord->id, 'error', 'error', $e->getMessage());

            throw $e;
        }
    }

    private function log(int $documentId, int $jobId, string $step, string $level, string $message): void
    {
        DocumentProcessingLog::create([
            'document_id' => $documentId,
            'job_id' => $jobId,
            'step' => $step,
            'level' => $level,
            'message' => $message,
            'created_at' => now(),
        ]);
    }
}
