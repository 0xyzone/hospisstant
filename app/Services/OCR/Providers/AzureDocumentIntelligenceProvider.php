<?php

namespace App\Services\OCR\Providers;

use App\Models\SystemSetting;
use App\Services\OCR\Contracts\OcrProviderInterface;
use App\Services\OCR\OcrResultData;
use Illuminate\Support\Facades\Http;

class AzureDocumentIntelligenceProvider implements OcrProviderInterface
{
    public function getName(): string
    {
        return 'azure_di';
    }

    public function isConfigured(): bool
    {
        return filled($this->getEndpoint()) && filled($this->getApiKey());
    }

    public function recognize(string $absoluteFilePath, array $options = []): OcrResultData
    {
        $endpoint = rtrim((string) $this->getEndpoint(), '/');
        $key = $this->getApiKey();

        if (! $endpoint || ! $key) {
            return new OcrResultData($this->getName(), null, null, null, null, 'failed', 'Azure Document Intelligence credentials are not configured.');
        }

        $content = @file_get_contents($absoluteFilePath);
        if ($content === false) {
            return new OcrResultData($this->getName(), null, null, null, null, 'failed', 'Unable to read file.');
        }

        $analyzeUrl = "{$endpoint}/documentintelligence/documentModels/prebuilt-read:analyze?api-version=2024-11-30";
        $submit = Http::timeout(30)
            ->withHeaders(['Ocp-Apim-Subscription-Key' => $key])
            ->withBody($content, mime_content_type($absoluteFilePath) ?: 'application/octet-stream')
            ->post($analyzeUrl);

        if ($submit->failed()) {
            return new OcrResultData($this->getName(), null, null, null, $submit->body(), 'failed', 'Azure DI submit failed: ' . $submit->status());
        }

        $operationLocation = $submit->header('Operation-Location');
        if (! $operationLocation) {
            return new OcrResultData($this->getName(), null, null, null, $submit->body(), 'failed', 'Missing Operation-Location header.');
        }

        for ($i = 0; $i < 15; $i++) {
            sleep(1);
            $poll = Http::timeout(20)->withHeaders(['Ocp-Apim-Subscription-Key' => $key])->get($operationLocation);
            $status = $poll->json('status');
            if ($status === 'succeeded') {
                $text = $poll->json('analyzeResult.content');

                return new OcrResultData(
                    provider: $this->getName(),
                    rawText: $text,
                    confidence: 88.0,
                    languageDetected: 'en',
                    rawPayload: $poll->body(),
                    status: 'completed',
                );
            }
            if ($status === 'failed') {
                return new OcrResultData($this->getName(), null, null, null, $poll->body(), 'failed', 'Azure DI analysis failed.');
            }
        }

        return new OcrResultData($this->getName(), null, null, null, null, 'failed', 'Azure DI polling timed out.');
    }

    private function getEndpoint(): ?string
    {
        return SystemSetting::getValue('ocr.azure_endpoint') ?: config('services.azure_di.endpoint');
    }

    private function getApiKey(): ?string
    {
        return SystemSetting::getValue('ocr.azure_api_key') ?: config('services.azure_di.key');
    }
}
