<?php

namespace App\Services\OCR\Contracts;

use App\Services\OCR\OcrResultData;

interface OcrProviderInterface
{
    public function getName(): string;

    public function isConfigured(): bool;

    /**
     * @param array<string, mixed> $options
     */
    public function recognize(string $absoluteFilePath, array $options = []): OcrResultData;
}
