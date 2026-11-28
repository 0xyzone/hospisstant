<?php

namespace App\Services\OCR\Providers;

use App\Services\OCR\Contracts\OcrProviderInterface;
use App\Services\OCR\OcrResultData;

class NullOcrProvider implements OcrProviderInterface
{
    public function getName(): string
    {
        return 'manual';
    }

    public function isConfigured(): bool
    {
        return true;
    }

    public function recognize(string $absoluteFilePath, array $options = []): OcrResultData
    {
        return new OcrResultData(
            provider: 'manual',
            rawText: null,
            confidence: 0.0,
            languageDetected: null,
            rawPayload: null,
            status: 'completed',
            errorMessage: 'No external OCR provider configured. Ready for manual verification.',
        );
    }
}
