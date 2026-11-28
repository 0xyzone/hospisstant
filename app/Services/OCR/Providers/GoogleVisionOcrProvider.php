<?php

namespace App\Services\OCR\Providers;

use App\Models\SystemSetting;
use App\Services\OCR\Contracts\OcrProviderInterface;
use App\Services\OCR\OcrResultData;
use Illuminate\Support\Facades\Http;

class GoogleVisionOcrProvider implements OcrProviderInterface
{
    public function getName(): string
    {
        return 'google_vision';
    }

    public function isConfigured(): bool
    {
        return filled($this->getApiKey());
    }

    public function recognize(string $absoluteFilePath, array $options = []): OcrResultData
    {
        $apiKey = $this->getApiKey();
        if (! $apiKey) {
            return new OcrResultData($this->getName(), null, null, null, null, 'failed', 'Google Vision API key is not configured.');
        }

        $content = @file_get_contents($absoluteFilePath);
        if ($content === false) {
            return new OcrResultData($this->getName(), null, null, null, null, 'failed', 'Unable to read image file.');
        }

        $response = Http::timeout(45)->post("https://vision.googleapis.com/v1/images:annotate?key={$apiKey}", [
            'requests' => [[
                'image' => ['content' => base64_encode($content)],
                'features' => [['type' => 'DOCUMENT_TEXT_DETECTION']],
                'imageContext' => ['languageHints' => ['en', 'ne']],
            ]],
        ]);

        if ($response->failed()) {
            return new OcrResultData($this->getName(), null, null, null, $response->body(), 'failed', 'Google Vision API error: ' . $response->status());
        }

        $json = $response->json();
        $annotation = $json['responses'][0]['fullTextAnnotation'] ?? null;
        $text = $annotation['text'] ?? ($json['responses'][0]['textAnnotations'][0]['description'] ?? null);
        $confidence = $this->extractAverageConfidence($annotation);
        $lang = $annotation['pages'][0]['property']['detectedLanguages'][0]['languageCode'] ?? null;

        return new OcrResultData(
            provider: $this->getName(),
            rawText: $text,
            confidence: $confidence,
            languageDetected: $lang,
            rawPayload: $response->body(),
            status: 'completed',
        );
    }

    private function getApiKey(): ?string
    {
        return SystemSetting::getValue('ocr.google_vision_api_key') ?: config('services.google_vision.key');
    }

    /**
     * @param array<string, mixed>|null $annotation
     */
    private function extractAverageConfidence(?array $annotation): ?float
    {
        if (! $annotation || empty($annotation['pages'])) {
            return null;
        }

        $sum = 0.0;
        $count = 0;
        foreach ($annotation['pages'] as $page) {
            if (isset($page['confidence'])) {
                $sum += ((float) $page['confidence']) * 100;
                $count++;
            }
        }

        return $count > 0 ? round($sum / $count, 2) : 85.0;
    }
}
