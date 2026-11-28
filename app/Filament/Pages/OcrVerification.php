<?php

namespace App\Filament\Pages;

use App\Jobs\ProcessDocumentJob;
use App\Models\Document;
use App\Models\DocumentCategory;
use App\Models\DocumentExtraction;
use App\Models\DocumentOcrResult;
use App\Models\Encounter;
use App\Models\Hospital;
use App\Models\Patient;
use App\Models\PatientIdentifier;
use App\Services\AI\DocumentIntelligenceService;
use App\Services\AuditService;
use App\Services\Document\DocumentRelationshipService;
use App\Services\Nepal\BikramSambatService;
use App\Services\PatientMatchingService;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Computed;
use UnitEnum;

class OcrVerification extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCheckBadge;

    protected static string|UnitEnum|null $navigationGroup = 'Document Workflow';

    protected static ?string $navigationLabel = 'OCR Verification';

    protected static ?int $navigationSort = 2;

    public static function getNavigationBadge(): ?string
    {
        $count = Document::query()->whereIn('processing_status', ['awaiting_verification', 'pending', 'failed'])->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    protected string $view = 'filament.pages.ocr-verification';

    public ?int $documentId = null;

    // Editable verification form fields
    public string $documentTitle = '';

    public ?int $patient_id = null;

    public ?int $hospital_id = null;

    public ?int $encounter_id = null;

    public ?int $document_category_id = null;

    public ?string $document_date = null;

    public ?string $document_date_bs = null;

    public ?string $bill_number = null;

    public ?string $receipt_number = null;

    public ?string $report_number = null;

    public ?string $registration_number = null;

    public ?string $total_amount = null;

    public ?string $doctor_name = null;

    public ?string $department = null;

    public ?string $extracted_patient_name = null;

    public ?string $extracted_patient_phone = null;

    public string $new_encounter_visit_type = 'opd';

    public bool $create_new_patient = false;

    public bool $create_new_encounter = false;

    public static function canAccess(): bool
    {
        return auth()->user()?->can('documents.verify_ocr') ?? false;
    }

    public function mount(): void
    {
        $docId = request('document');
        if ($docId) {
            $this->loadDocument((int) $docId);
        } else {
            $next = Document::query()
                ->whereIn('processing_status', ['awaiting_verification', 'pending', 'failed'])
                ->latest()
                ->first();
            if ($next) {
                $this->loadDocument($next->id);
            }
        }
    }

    public function loadDocument(int $id): void
    {
        $doc = Document::with(['extraction', 'latestOcrResult', 'originalFile', 'processedFile', 'hospital', 'patient', 'encounter', 'category'])->find($id);
        if (! $doc) {
            return;
        }

        $this->documentId = $doc->id;
        $this->documentTitle = $doc->title;
        $this->patient_id = $doc->patient_id ?? $doc->extraction?->suggested_patient_id;
        $this->hospital_id = $doc->hospital_id ?? $doc->extraction?->suggested_hospital_id;
        $this->encounter_id = $doc->encounter_id ?? $doc->extraction?->suggested_encounter_id;
        $this->document_category_id = $doc->document_category_id ?? $doc->extraction?->suggested_category_id;
        $this->document_date = $doc->document_date?->format('Y-m-d');
        $this->document_date_bs = $doc->document_date_bs;
        $this->bill_number = $doc->bill_number;
        $this->receipt_number = $doc->receipt_number;
        $this->report_number = $doc->report_number;
        $this->registration_number = $doc->registration_number;
        $this->total_amount = $doc->total_amount !== null ? (string) $doc->total_amount : null;

        $extracted = $doc->extraction?->extracted_data ?? [];
        $this->extracted_patient_name = $extracted['patient']['full_name'] ?? null;
        $this->extracted_patient_phone = $extracted['patient']['phone'] ?? null;
        $this->doctor_name = $extracted['hospital']['doctor_name'] ?? ($extracted['medical']['referring_doctor'] ?? null);
        $this->department = $extracted['hospital']['department'] ?? null;
        $this->create_new_patient = false;
        $this->create_new_encounter = false;
    }

    #[Computed]
    public function document(): ?Document
    {
        if (! $this->documentId) {
            return null;
        }

        return Document::with(['extraction', 'latestOcrResult', 'originalFile', 'processedFile', 'hospital', 'patient', 'encounter', 'category'])->find($this->documentId);
    }

    #[Computed]
    public function pendingQueue(): Collection
    {
        return Document::query()
            ->whereIn('processing_status', ['awaiting_verification', 'pending', 'failed'])
            ->latest()
            ->limit(25)
            ->get();
    }

    #[Computed]
    public function hospitals(): Collection
    {
        return Hospital::query()->where('is_active', true)->orderBy('name')->get();
    }

    #[Computed]
    public function categories(): Collection
    {
        return DocumentCategory::query()->where('is_active', true)->orderBy('sort_order')->get();
    }

    #[Computed]
    public function patients(): Collection
    {
        return Patient::query()->whereNull('merged_into_patient_id')->orderByDesc('id')->limit(50)->get();
    }

    #[Computed]
    public function patientEncounters(): Collection
    {
        if (! $this->patient_id) {
            return collect();
        }

        return Encounter::query()->with('hospital')->where('patient_id', $this->patient_id)->orderByDesc('visit_date')->get();
    }

    public function confirmVerification(DocumentRelationshipService $relationshipService): void
    {
        $doc = $this->document;
        if (! $doc) {
            return;
        }

        DB::transaction(function () use ($doc, $relationshipService): void {
            $userId = auth()->id();

            if ($this->create_new_patient && $this->extracted_patient_name) {
                $patient = Patient::create([
                    'full_name' => $this->extracted_patient_name,
                    'phone' => $this->extracted_patient_phone,
                    'created_by' => $userId,
                ]);
                $this->patient_id = $patient->id;
                AuditService::log('patient.created', $patient, null, ['source' => 'ocr_verification']);
            }

            if ($this->patient_id && $this->registration_number) {
                PatientIdentifier::firstOrCreate(
                    [
                        'patient_id' => $this->patient_id,
                        'hospital_id' => $this->hospital_id,
                        'identifier_type' => 'hospital_reg_no',
                        'identifier_value' => trim($this->registration_number),
                    ],
                    ['is_primary' => true]
                );
            }

            if ($this->create_new_encounter && $this->patient_id && $this->hospital_id) {
                $encounter = Encounter::create([
                    'patient_id' => $this->patient_id,
                    'hospital_id' => $this->hospital_id,
                    'hospital_registration_no' => $this->registration_number,
                    'visit_date' => $this->document_date ?: now()->format('Y-m-d'),
                    'department' => $this->department,
                    'doctor_name' => $this->doctor_name,
                    'visit_type' => $this->new_encounter_visit_type,
                    'status' => 'active',
                    'created_by' => $userId,
                ]);
                $this->encounter_id = $encounter->id;
                AuditService::log('encounter.created', $encounter, null, ['source' => 'ocr_verification']);
            }

            $doc->update([
                'title' => $this->documentTitle,
                'patient_id' => $this->patient_id,
                'hospital_id' => $this->hospital_id,
                'encounter_id' => $this->encounter_id,
                'document_category_id' => $this->document_category_id,
                'document_date' => $this->document_date ?: null,
                'document_date_bs' => $this->document_date ? BikramSambatService::adToBs($this->document_date) : $this->document_date_bs,
                'bill_number' => $this->bill_number ?: null,
                'receipt_number' => $this->receipt_number ?: null,
                'report_number' => $this->report_number ?: null,
                'registration_number' => $this->registration_number ?: null,
                'total_amount' => $this->total_amount !== null && $this->total_amount !== '' ? (float) $this->total_amount : null,
                'processing_status' => 'verified',
                'verification_status' => 'verified',
                'verified_by' => $userId,
                'verified_at' => now(),
            ]);

            if ($doc->extraction) {
                $doc->extraction->update([
                    'user_corrections' => [
                        'title' => $this->documentTitle,
                        'patient_id' => $this->patient_id,
                        'hospital_id' => $this->hospital_id,
                        'encounter_id' => $this->encounter_id,
                        'document_category_id' => $this->document_category_id,
                        'document_date' => $this->document_date,
                        'bill_number' => $this->bill_number,
                        'total_amount' => $this->total_amount,
                    ],
                    'is_confirmed' => true,
                    'confirmed_by' => $userId,
                    'confirmed_at' => now(),
                ]);
            }

            $relationshipService->suggestDocumentRelationships($doc->fresh());
            AuditService::log('ocr.verified', $doc);
        });

        Notification::make()
            ->title('Document verified & saved')
            ->success()
            ->send();

        $this->redirect(route('filament.admin.pages.document-viewer', ['document' => $doc->id]));
    }

    public function rejectOcr(): void
    {
        $doc = $this->document;
        if (! $doc) {
            return;
        }

        $doc->update([
            'processing_status' => 'rejected',
            'verification_status' => 'rejected',
        ]);
        AuditService::log('ocr.rejected', $doc);

        Notification::make()->title('OCR result rejected')->warning()->send();
    }

    public function reprocess(
        \App\Services\OCR\OcrManager $ocrManager,
        DocumentIntelligenceService $intelligence,
        PatientMatchingService $patientMatcher,
        DocumentRelationshipService $relationshipService,
    ): void {
        $doc = $this->document;
        if (! $doc) {
            return;
        }

        if ($ocrManager->resolve()->getName() === 'manual' && filled($doc->latestOcrResult?->raw_text)) {
            $this->applyBrowserOcr(
                (string) $doc->latestOcrResult->raw_text,
                $intelligence,
                $patientMatcher,
                $relationshipService,
            );

            return;
        }

        ProcessDocumentJob::dispatchSync($doc->id);
        $this->loadDocument($doc->id);
        Notification::make()->title('Document reprocessed')->info()->send();
    }

    public function applyBrowserOcr(
        string $rawText,
        DocumentIntelligenceService $intelligence,
        PatientMatchingService $patientMatcher,
        DocumentRelationshipService $relationshipService,
    ): void {
        $doc = $this->document;
        if (! $doc || trim($rawText) === '') {
            return;
        }

        $ocrResult = DocumentOcrResult::create([
            'document_id' => $doc->id,
            'provider' => 'tesseract_js',
            'raw_text' => trim($rawText),
            'language_detected' => 'en',
            'overall_confidence' => 78.0,
            'status' => 'completed',
            'processed_at' => now(),
        ]);

        $analysis = $intelligence->analyze($ocrResult->raw_text, $doc->hospital);
        $extractedPatient = $analysis['extracted_data']['patient'] ?? [];
        $patientCandidates = $patientMatcher->findCandidates(
            name: $extractedPatient['full_name'] ?? null,
            phone: $extractedPatient['phone'] ?? null,
            hospitalRegNo: $extractedPatient['registration_number'] ?? null,
            hospitalId: $analysis['hospital_id'] ?? $doc->hospital_id,
        );

        $suggestedPatientId = $doc->patient_id ?? ($patientCandidates->first()['patient']->id ?? null);

        $docUpdates = [
            'processing_status' => 'awaiting_verification',
            'classification_confidence' => $analysis['classification_confidence'],
        ];
        if (! $doc->hospital_id && $analysis['hospital_id']) {
            $docUpdates['hospital_id'] = $analysis['hospital_id'];
        }
        if (! $doc->document_category_id && $analysis['category_id']) {
            $docUpdates['document_category_id'] = $analysis['category_id'];
        }
        if (! $doc->document_date && $analysis['normalized_ad_date']) {
            $docUpdates['document_date'] = $analysis['normalized_ad_date'];
            $docUpdates['document_date_bs'] = $analysis['bs_date'];
            $docUpdates['extracted_date_text'] = $analysis['extracted_date_text'];
        }
        foreach (['bill_number', 'receipt_number', 'report_number', 'registration_number'] as $numField) {
            $val = $analysis['extracted_data']['document'][$numField] ?? null;
            if (empty($doc->{$numField}) && ! empty($val)) {
                $docUpdates[$numField] = $val;
            }
        }
        if ($doc->total_amount === null && isset($analysis['extracted_data']['financial']['total_amount'])) {
            $docUpdates['total_amount'] = $analysis['extracted_data']['financial']['total_amount'];
        }

        $doc->update($docUpdates);
        $doc->refresh();
        $encounterCandidates = $relationshipService->suggestEncounters($doc);

        DocumentExtraction::updateOrCreate(
            ['document_id' => $doc->id],
            [
                'ocr_result_id' => $ocrResult->id,
                'extracted_data' => $analysis['extracted_data'],
                'field_confidences' => $analysis['field_confidences'],
                'low_confidence_fields' => $analysis['low_confidence_fields'],
                'suggested_category_id' => $analysis['category_id'],
                'suggested_patient_id' => $suggestedPatientId,
                'suggested_hospital_id' => $analysis['hospital_id'],
                'suggested_encounter_id' => $doc->encounter_id ?? ($encounterCandidates->first()['encounter']->id ?? null),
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
            ]
        );

        $this->loadDocument($doc->id);
        Notification::make()->title('Browser OCR extracted fields')->success()->send();
    }
}
