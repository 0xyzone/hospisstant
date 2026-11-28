<?php

namespace App\Services\OCR\Providers;

use App\Models\SystemSetting;
use App\Services\OCR\Contracts\OcrProviderInterface;
use App\Services\OCR\OcrResultData;
use Illuminate\Support\Facades\Http;

class GeminiOcrProvider implements OcrProviderInterface
{
    public function getName(): string
    {
        return 'gemini_ai';
    }

    public function isConfigured(): bool
    {
        return filled($this->getApiKey());
    }

    public function recognize(string $absoluteFilePath, array $options = []): OcrResultData
    {
        $apiKey = $this->getApiKey();
        if (! $apiKey) {
            return new OcrResultData($this->getName(), null, null, null, null, 'failed', 'Gemini API key is not configured.');
        }

        $content = @file_get_contents($absoluteFilePath);
        if ($content === false) {
            return new OcrResultData($this->getName(), null, null, null, null, 'failed', 'Unable to read document file.');
        }

        $mimeType = mime_content_type($absoluteFilePath) ?: 'image/jpeg';
        $prompt = 'Transcribe all visible text from this hospital bill, receipt, prescription, or medical report verbatim (both English and Nepali Unicode). Preserve line breaks and labels like Name, Age/Gender, Hos. No., IP No., Receipt No., Bill No., Date, Sub Total, Discount, Total, Paid Amount, Due Amount, and LabNo. Do not invent or summarize.';

        $response = Http::timeout(45)->post(
            "https://generativelanguage.googleapis.com/v1beta/models/gemini-2.5-flash:generateContent?key={$apiKey}",
            [
                'contents' => [[
                    'parts' => [
                        ['text' => $prompt],
                        [
                            'inline_data' => [
                                'mime_type' => $mimeType,
                                'data' => base64_encode($content),
                            ],
                        ],
                    ],
                ]],
            ]
        );

        if ($response->failed()) {
            return new OcrResultData($this->getName(), null, null, null, $response->body(), 'failed', 'Gemini API error: ' . $response->status());
        }

        $text = $response->json('candidates.0.content.parts.0.text');
        $text = is_string($text) ? trim($text) : null;

        return new OcrResultData(
            provider: $this->getName(),
            rawText: $text !== '' ? $text : null,
            confidence: $text ? 92.0 : 0.0,
            languageDetected: 'en',
            rawPayload: $response->body(),
            status: 'completed',
        );
    }

    private function getApiKey(): ?string
    {
        return SystemSetting::getValue('ocr.gemini_api_key') ?: config('services.gemini.key');
    }
}
