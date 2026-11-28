<?php

namespace App\Services\OCR;

final readonly class OcrResultData
{
    public function __construct(
        public string $provider,
        public ?string $rawText,
        public ?float $confidence = null,
        public ?string $languageDetected = null,
        public ?string $rawPayload = null,
        public string $status = 'completed',
        public ?string $errorMessage = null,
    ) {}
}
