<?php

namespace App\Filament\Pages;

use App\Jobs\ProcessDocumentJob;
use App\Models\Document;
use App\Models\DocumentCategory;
use App\Models\Encounter;
use App\Models\Hospital;
use App\Models\Patient;
use App\Models\PatientIdentifier;
use App\Models\SystemSetting;
use App\Services\AuditService;
use App\Services\Document\ImageProcessingService;
use App\Services\Lab\LabReportFetcherService;
use App\Services\Nepal\BikramSambatService;
use App\Services\OCR\OcrManager;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\WithFileUploads;
use UnitEnum;

class DocumentCapture extends Page
{
    use WithFileUploads;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCamera;

    protected static string|UnitEnum|null $navigationGroup = 'Document Workflow';

    protected static ?string $navigationLabel = 'Capture & Upload';

    protected static ?int $navigationSort = 1;

    protected string $view = 'filament.pages.document-capture';

    public ?int $patient_id = null;

    public ?int $hospital_id = null;

    public ?int $encounter_id = null;

    public ?int $document_category_id = null;

    public string $documentTitle = '';

    public ?string $document_date = null;

    public string $notes = '';

    /** @var array<int, \Livewire\Features\SupportFileUploads\TemporaryUploadedFile> */
    public array $uploadedFiles = [];

    /** @var array<int, array{dataUrl: string, filename: string, rotate: int, brightness: int, contrast: int, sharpen: int, grayscale: bool, enhance_bill: bool, crop: ?array}> */
    public array $capturedPages = [];

    public int $rotate = 0;

    public int $brightness = 4;

    public int $contrast = 12;

    public int $sharpen = 10;

    public bool $grayscale = false;

    public bool $enhance_bill = true;

    public string $patientSearch = '';

    public string $hos_no = '';

    public string $lab_no = '';

    public string $bs_year = '';

    public bool $serverOcrConfigured = false;

    public string $captureAlertType = '';

    public string $captureAlertMessage = '';

    public ?int $lastProcessedDocumentId = null;

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user !== null && ($user->can('documents.upload') || $user->can('documents.capture'));
    }

    public function mount(OcrManager $ocrManager): void
    {
        $this->serverOcrConfigured = $ocrManager->resolve()->getName() !== 'manual';
        $this->document_date = now()->format('Y-m-d');
        $this->bs_year = substr((string) BikramSambatService::adToBs(now()), 0, 4);
        if (request()->filled('patient_id')) {
            $this->patient_id = (int) request('patient_id');
        }
        if (request()->filled('hospital_id')) {
            $this->hospital_id = (int) request('hospital_id');
        }
        if (request()->filled('encounter_id')) {
            $this->encounter_id = (int) request('encounter_id');
            $enc = Encounter::find($this->encounter_id);
            if ($enc) {
                $this->patient_id = $enc->patient_id;
                $this->hospital_id = $enc->hospital_id;
                if ($enc->hospital_registration_no) {
                    $this->hos_no = $enc->hospital_registration_no;
                }
            }
        }
        if ($this->hos_no === '' && $this->patient_id) {
            $this->prefillHosNo();
        }
    }

    public function updatedPatientId(): void
    {
        $this->prefillHosNo();
    }

    public function updatedHospitalId(): void
    {
        $this->prefillHosNo();
    }

    private function prefillHosNo(): void
    {
        if (! $this->patient_id) {
            return;
        }

        $ident = PatientIdentifier::query()
            ->where('patient_id', $this->patient_id)
            ->when($this->hospital_id, fn ($q) => $q->where('hospital_id', $this->hospital_id))
            ->value('identifier_value');

        if ($ident) {
            $this->hos_no = $ident;
            return;
        }

        $encReg = Encounter::query()
            ->where('patient_id', $this->patient_id)
            ->when($this->hospital_id, fn ($q) => $q->where('hospital_id', $this->hospital_id))
            ->whereNotNull('hospital_registration_no')
            ->latest('visit_date')
            ->value('hospital_registration_no');

        if ($encReg) {
            $this->hos_no = $encReg;
        }
    }

    #[Computed]
    public function labReportPreviewUrl(): ?string
    {
        if (! $this->hospital_id || trim($this->hos_no) === '' || trim($this->lab_no) === '') {
            return null;
        }

        $hospital = Hospital::find($this->hospital_id);
        if (! $hospital) {
            return null;
        }

        return app(LabReportFetcherService::class)->buildUrl($hospital, $this->hos_no, $this->lab_no, $this->bs_year);
    }

    public function fetchLabReport(LabReportFetcherService $fetcher): void
    {
        if (! $this->hospital_id) {
            Notification::make()->title('Please select a Hospital (e.g., Bir Hospital)')->warning()->send();

            return;
        }
        if (trim($this->hos_no) === '' || trim($this->lab_no) === '') {
            Notification::make()->title('Hospital No (Hos. No.) and Lab No are required')->warning()->send();

            return;
        }

        $hospital = Hospital::findOrFail($this->hospital_id);

        try {
            $document = $fetcher->fetchAndCreateDocument(
                hospital: $hospital,
                hosNo: $this->hos_no,
                labNo: $this->lab_no,
                bsYear: $this->bs_year,
                patientId: $this->patient_id,
                encounterId: $this->encounter_id,
                userId: auth()->id(),
            );

            Notification::make()
                ->title("Lab report #{$this->bs_year}-N" . ltrim($this->lab_no, 'Nn') . ' fetched & archived')
                ->success()
                ->send();

            $this->redirect(route('filament.admin.pages.document-viewer', ['document' => $document->id]));
        } catch (\Throwable $e) {
            Notification::make()
                ->title('Could not fetch lab report')
                ->body($e->getMessage())
                ->danger()
                ->send();
        }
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
    public function patientOptions(): Collection
    {
        return Patient::query()
            ->whereNull('merged_into_patient_id')
            ->when($this->patientSearch !== '', function ($q): void {
                $term = trim($this->patientSearch);
                $q->where(function ($sub) use ($term): void {
                    $sub->where('full_name', 'like', "%{$term}%")
                        ->orWhere('patient_code', 'like', "%{$term}%")
                        ->orWhere('phone', 'like', "%{$term}%");
                });
            })
            ->orderByDesc('id')
            ->limit(25)
            ->get();
    }

    #[Computed]
    public function encounterOptions(): Collection
    {
        if (! $this->patient_id) {
            return collect();
        }

        return Encounter::query()
            ->with('hospital')
            ->where('patient_id', $this->patient_id)
            ->orderByDesc('visit_date')
            ->limit(20)
            ->get();
    }

    public function dismissCaptureAlert(): void
    {
        $this->captureAlertType = '';
        $this->captureAlertMessage = '';
        $this->lastProcessedDocumentId = null;
    }

    public function captureAndProcessNow(
        string $dataUrl,
        string $filename,
        int $rotate = 0,
        int $brightness = 4,
        int $contrast = 12,
        int $sharpen = 10,
        bool $grayscale = false,
        bool $enhanceBill = true,
        ?array $crop = null,
        ?string $clientOcrText = null,
        ImageProcessingService $imageService = null,
    ): void {
        $imageService ??= app(ImageProcessingService::class);
        $userId = auth()->id();

        $this->captureAlertType = '';
        $this->captureAlertMessage = '';
        $this->lastProcessedDocumentId = null;

        $doc = Document::create([
            'patient_id' => $this->patient_id,
            'hospital_id' => $this->hospital_id,
            'encounter_id' => $this->encounter_id,
            'document_category_id' => $this->document_category_id,
            'title' => $this->documentTitle !== '' ? $this->documentTitle : 'Captured Document ' . now()->format('Y-m-d H:i'),
            'document_date' => $this->document_date,
            'document_date_bs' => $this->document_date ? BikramSambatService::adToBs($this->document_date) : null,
            'source_type' => 'camera',
            'processing_status' => 'pending',
            'verification_status' => 'unverified',
            'notes' => $this->notes !== '' ? $this->notes : null,
            'uploaded_by' => $userId,
        ]);

        $imageService->storeOriginalFromBase64($doc, $dataUrl, $filename, $userId);
        AuditService::log('document.captured', $doc, null, ['source' => 'camera']);

        $imageOptions = [
            'rotate' => $rotate,
            'brightness' => $brightness,
            'contrast' => $contrast,
            'sharpen' => $sharpen,
            'grayscale' => $grayscale,
            'enhance_bill' => $enhanceBill,
            'crop' => $crop,
        ];

        try {
            ProcessDocumentJob::dispatchSync($doc->id, $imageOptions, null, $clientOcrText);
        } catch (\Throwable $e) {
            $this->captureAlertType = 'error';
            $this->captureAlertMessage = 'OCR processing error: ' . $e->getMessage();
            $this->lastProcessedDocumentId = $doc->id;

            return;
        }

        $doc = $doc->fresh(['latestOcrResult', 'extraction']);
        $ocr = $doc?->latestOcrResult;
        $extracted = $doc?->extraction?->extracted_data ?? [];

        if (! $ocr || $ocr->status === 'failed' || trim((string) $ocr->raw_text) === '') {
            $this->captureAlertType = 'error';
            $this->captureAlertMessage = $ocr?->error_message
                ?: 'Something went wrong extracting text from the captured image. Please retake in clearer lighting or verify manually.';
            $this->lastProcessedDocumentId = $doc?->id;

            return;
        }

        $filledCount = collect([
            $extracted['patient']['full_name'] ?? null,
            $doc->hospital_id,
            $doc->bill_number ?: ($doc->receipt_number ?: $doc->report_number),
            $doc->total_amount,
            $doc->registration_number,
        ])->filter(fn ($v) => $v !== null && $v !== '')->count();

        if ($filledCount < 2) {
            $this->captureAlertType = 'warning';
            $this->captureAlertMessage = 'The image was captured, but key bill/report fields could not be extracted clearly. Please retake closer to the document or fill them manually.';
            $this->lastProcessedDocumentId = $doc->id;

            return;
        }

        Notification::make()
            ->title('Document scanned & fields extracted')
            ->success()
            ->send();

        $this->redirect(route('filament.admin.pages.ocr-verification', ['document' => $doc->id]));
    }

    public function saveUploadedDocuments(ImageProcessingService $imageService): void
    {
        if (empty($this->uploadedFiles)) {
            Notification::make()->title('No files selected')->warning()->send();

            return;
        }

        $createdDocuments = [];
        $userId = auth()->id();

        foreach ($this->uploadedFiles as $file) {
            $mime = $file->getMimeType() ?? '';
            $sourceType = str_contains($mime, 'pdf') ? 'pdf' : (count($this->uploadedFiles) > 1 ? 'batch' : 'upload');

            $doc = Document::create([
                'patient_id' => $this->patient_id,
                'hospital_id' => $this->hospital_id,
                'encounter_id' => $this->encounter_id,
                'document_category_id' => $this->document_category_id,
                'title' => $this->documentTitle !== '' ? $this->documentTitle : pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME),
                'document_date' => $this->document_date,
                'document_date_bs' => $this->document_date ? BikramSambatService::adToBs($this->document_date) : null,
                'source_type' => $sourceType,
                'processing_status' => 'pending',
                'verification_status' => 'unverified',
                'notes' => $this->notes !== '' ? $this->notes : null,
                'uploaded_by' => $userId,
            ]);

            $imageService->storeOriginal($doc, $file, $userId);
            AuditService::log('document.uploaded', $doc, null, ['filename' => $file->getClientOriginalName()]);

            ProcessDocumentJob::dispatchSync($doc->id, [
                'rotate' => $this->rotate,
                'brightness' => $this->brightness,
                'contrast' => $this->contrast,
                'sharpen' => $this->sharpen,
                'grayscale' => $this->grayscale,
                'enhance_bill' => $this->enhance_bill,
            ]);

            $createdDocuments[] = $doc;
        }

        $this->uploadedFiles = [];
        $this->documentTitle = '';
        $this->notes = '';

        $firstDoc = $createdDocuments[0] ?? null;
        if ($firstDoc) {
            $this->redirect(route('filament.admin.pages.ocr-verification', ['document' => $firstDoc->id]));
        }
    }
}
