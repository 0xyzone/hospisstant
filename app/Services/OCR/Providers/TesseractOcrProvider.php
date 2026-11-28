<?php

namespace App\Services\OCR\Providers;

use App\Services\OCR\Contracts\OcrProviderInterface;
use App\Services\OCR\OcrResultData;
use Illuminate\Support\Facades\Process;

class TesseractOcrProvider implements OcrProviderInterface
{
    public function getName(): string
    {
        return 'tesseract';
    }

    public function isConfigured(): bool
    {
        $result = Process::run('which tesseract');

        return $result->successful() && trim($result->output()) !== '';
    }

    public function recognize(string $absoluteFilePath, array $options = []): OcrResultData
    {
        if (! $this->isConfigured()) {
            return new OcrResultData($this->getName(), null, null, null, null, 'failed', 'Tesseract binary is not installed on this server.');
        }

        $langs = $options['languages'] ?? 'eng+nep';
        $result = Process::timeout(60)->run(['tesseract', $absoluteFilePath, 'stdout', '-l', $langs]);

        if (! $result->successful()) {
            // Fallback to English only if Nepali traineddata is missing
            $result = Process::timeout(60)->run(['tesseract', $absoluteFilePath, 'stdout', '-l', 'eng']);
        }

        if (! $result->successful()) {
            return new OcrResultData($this->getName(), null, null, null, $result->errorOutput(), 'failed', 'Tesseract execution failed.');
        }

        $text = trim($result->output());

        return new OcrResultData(
            provider: $this->getName(),
            rawText: $text !== '' ? $text : null,
            confidence: $text !== '' ? 72.0 : 0.0,
            languageDetected: 'en',
            rawPayload: null,
            status: 'completed',
        );
    }
}
