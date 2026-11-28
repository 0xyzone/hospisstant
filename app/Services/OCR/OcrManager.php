<?php

namespace App\Services\OCR;

use App\Models\SystemSetting;
use App\Services\OCR\Contracts\OcrProviderInterface;
use App\Services\OCR\Providers\AzureDocumentIntelligenceProvider;
use App\Services\OCR\Providers\GeminiOcrProvider;
use App\Services\OCR\Providers\GoogleVisionOcrProvider;
use App\Services\OCR\Providers\NullOcrProvider;
use App\Services\OCR\Providers\TesseractOcrProvider;

final class OcrManager
{
    public function resolve(?string $preferred = null): OcrProviderInterface
    {
        $choice = $preferred ?: SystemSetting::getValue('ocr.provider', config('services.ocr.default', 'auto'));

        $providers = match ($choice) {
            'gemini_ai' => [new GeminiOcrProvider(), new TesseractOcrProvider(), new NullOcrProvider()],
            'google_vision' => [new GoogleVisionOcrProvider(), new TesseractOcrProvider(), new NullOcrProvider()],
            'azure_di' => [new AzureDocumentIntelligenceProvider(), new TesseractOcrProvider(), new NullOcrProvider()],
            'tesseract' => [new TesseractOcrProvider(), new NullOcrProvider()],
            'manual' => [new NullOcrProvider()],
            default => [
                new GoogleVisionOcrProvider(),
                new AzureDocumentIntelligenceProvider(),
                new GeminiOcrProvider(),
                new TesseractOcrProvider(),
                new NullOcrProvider(),
            ],
        };

        foreach ($providers as $provider) {
            if ($provider->isConfigured()) {
                return $provider;
            }
        }

        return new NullOcrProvider();
    }
}
