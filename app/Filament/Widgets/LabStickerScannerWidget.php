<?php

namespace App\Filament\Widgets;

use App\Models\Hospital;
use App\Services\Lab\LabReportFetcherService;
use App\Services\Lab\LabStickerParser;
use App\Services\Nepal\BikramSambatService;
use App\Services\OCR\OcrManager;
use Filament\Notifications\Notification;
use Filament\Widgets\Widget;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;

class LabStickerScannerWidget extends Widget
{
    protected static ?int $sort = 0;

    protected int|string|array $columnSpan = 1;

    protected string $view = 'filament.widgets.lab-sticker-scanner-widget';

    public ?int $hospitalId = null;

    public string $hosNo = '';

    public string $labNo = '';

    public string $bsYear = '';

    public string $resolvedReportUrl = '';

    public string $lastOcrSnippet = '';

    public bool $serverOcrConfigured = false;

    public function mount(OcrManager $ocrManager): void
    {
        $this->bsYear = substr((string) BikramSambatService::adToBs(now()), 0, 4);
        $this->hospitalId = Hospital::query()
            ->where('is_active', true)
            ->get()
            ->first(fn (Hospital $h): bool => ! empty($h->ocr_profile['lab_portal']['base_url']))
            ?->id;

        $provider = $ocrManager->resolve();
        $this->serverOcrConfigured = $provider->getName() !== 'manual';
    }

    #[Computed]
    public function portalHospitals(): Collection
    {
        return Hospital::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get()
            ->filter(fn (Hospital $h): bool => ! empty($h->ocr_profile['lab_portal']['base_url']))
            ->values();
    }

    public function processStickerServerOcr(string $dataUrl, ?string $barcodeValue = null, OcrManager $ocrManager = null): void
    {
        $ocrManager ??= app(OcrManager::class);

        if ($barcodeValue) {
            $this->labNo = ltrim(trim($barcodeValue), 'Nn');
        }

        if (str_contains($dataUrl, ',')) {
            [, $dataUrl] = explode(',', $dataUrl, 2);
        }

        $binary = base64_decode($dataUrl, true);
        if ($binary === false) {
            return;
        }

        $tmpPath = sys_get_temp_dir() . '/sticker_' . uniqid() . '.jpg';
        file_put_contents($tmpPath, $binary);

        try {
            $provider = $ocrManager->resolve();
            $ocr = $provider->recognize($tmpPath);
            $this->lastOcrSnippet = \Illuminate\Support\Str::limit(trim((string) $ocr->rawText), 120);
            $parsed = LabStickerParser::parse($ocr->rawText, $barcodeValue);

            if ($parsed['hos_no']) {
                $this->hosNo = $parsed['hos_no'];
            }
            if ($parsed['lab_no']) {
                $this->labNo = $parsed['lab_no'];
            }
            if ($parsed['bs_year']) {
                $this->bsYear = $parsed['bs_year'];
            }

            $this->tryResolveAndRedirect();
        } finally {
            @unlink($tmpPath);
        }
    }

    public function applyClientOcrText(string $ocrText, ?string $barcodeValue = null): void
    {
        $this->lastOcrSnippet = \Illuminate\Support\Str::limit(trim($ocrText), 120);
        $parsed = LabStickerParser::parse($ocrText, $barcodeValue);

        if ($parsed['hos_no']) {
            $this->hosNo = $parsed['hos_no'];
        }
        if ($parsed['lab_no']) {
            $this->labNo = $parsed['lab_no'];
        }
        if ($parsed['bs_year']) {
            $this->bsYear = $parsed['bs_year'];
        }

        $this->tryResolveAndRedirect();
    }

    public function tryResolveAndRedirect(): void
    {
        if (! $this->hospitalId || trim($this->hosNo) === '' || trim($this->labNo) === '') {
            return;
        }

        $hospital = Hospital::find($this->hospitalId);
        if (! $hospital) {
            return;
        }

        $url = app(LabReportFetcherService::class)->buildUrl($hospital, $this->hosNo, $this->labNo, $this->bsYear);
        if ($url) {
            $this->resolvedReportUrl = $url;
            $this->dispatch('open-official-lab-report', url: $url);
        }
    }

    public function archiveAndView(LabReportFetcherService $fetcher): void
    {
        if (! $this->hospitalId || trim($this->hosNo) === '' || trim($this->labNo) === '') {
            Notification::make()->title('Hospital, Hos. No., and Lab No. are required')->warning()->send();

            return;
        }

        $hospital = Hospital::findOrFail($this->hospitalId);
        try {
            $doc = $fetcher->fetchAndCreateDocument(
                hospital: $hospital,
                hosNo: $this->hosNo,
                labNo: $this->labNo,
                bsYear: $this->bsYear,
                userId: auth()->id(),
            );
            $this->redirect(route('filament.admin.pages.document-viewer', ['document' => $doc->id]));
        } catch (\Throwable $e) {
            Notification::make()->title('Failed to archive report')->body($e->getMessage())->danger()->send();
        }
    }
}
