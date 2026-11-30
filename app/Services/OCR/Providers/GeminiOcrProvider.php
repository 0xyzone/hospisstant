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

        $mimeType = $this->detectMimeType($absoluteFilePath);
        $prompt = $options['prompt']
            ?? 'Transcribe all visible text from this hospital bill, invoice, receipt, prescription, or medical report verbatim (both English and Nepali Unicode). Preserve line breaks and labels like Name, Age/Gender, Hos. No., IP No., Invoice No., Receipt No., Bill No., Inv. Date, Rec. Date, Sub Total, Discount, Total, Paid Amount, Due Amount, and LabNo. Do not invent or summarize.';

        $models = $options['models']
            ?? ['gemini-3.8-flash', 'gemini-3.7-flash', 'gemini-3.6-flash', 'gemini-3.5-flash-lite'];
        $timeoutSeconds = (int) ($options['timeout'] ?? 35);
        $lastError = 'Gemini API request failed.';

        foreach ($models as $model) {
            try {
                $response = Http::connectTimeout(8)
                    ->timeout($timeoutSeconds)
                    ->withOptions([
                        'force_ip_resolve' => 'v4',
                    ])
                    ->post(
                        "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key={$apiKey}",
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

                if ($response->successful()) {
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

                $apiMsg = $response->json('error.message') ?? ('HTTP ' . $response->status());
                $lastError = "Gemini API error ({$model}): {$apiMsg}";

                if (! in_array($response->status(), [404, 429, 503], true)) {
                    return new OcrResultData($this->getName(), null, null, null, $response->body(), 'failed', $lastError);
                }
            } catch (\Throwable $e) {
                $lastError = 'Gemini request failed: ' . $e->getMessage();
            }
        }

        return new OcrResultData($this->getName(), null, null, null, null, 'failed', $lastError);
    }

    private function detectMimeType(string $path): string
    {
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));

        return match ($ext) {
            'jpg', 'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            'webp' => 'image/webp',
            'pdf' => 'application/pdf',
            default => (@mime_content_type($path) ?: 'image/jpeg'),
        };
    }

    private function getApiKey(): ?string
    {
        return SystemSetting::getValue('ocr.gemini_api_key') ?: config('services.gemini.key');
    }
}
