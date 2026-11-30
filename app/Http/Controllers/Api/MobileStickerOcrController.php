<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Hospital;
use App\Services\Lab\LabReportFetcherService;
use App\Services\Lab\LabStickerParser;
use App\Services\OCR\OcrManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Intervention\Image\Drivers\Gd\Driver as GdDriver;
use Intervention\Image\Drivers\Imagick\Driver as ImagickDriver;
use Intervention\Image\ImageManager;

class MobileStickerOcrController extends Controller
{
    public function __invoke(Request $request, OcrManager $ocrManager, LabReportFetcherService $fetcher): JsonResponse
    {
        $validated = $request->validate([
            'image_base64' => ['required', 'string', 'max:3500000'],
            'barcode' => ['nullable', 'string', 'max:40'],
            'hospital_code' => ['nullable', 'string', 'max:20'],
        ]);

        $rawBase64 = $validated['image_base64'];
        if (str_contains($rawBase64, ',')) {
            [, $rawBase64] = explode(',', $rawBase64, 2);
        }

        $binary = base64_decode($rawBase64, true);
        if ($binary === false) {
            return response()->json(['ok' => false, 'error' => 'Invalid image payload.'], 422);
        }

        $tmpPath = sys_get_temp_dir() . '/mob_sticker_' . uniqid() . '.jpg';
        file_put_contents($tmpPath, $binary);

        try {
            // Pre-enhance thermal sticker contrast & grayscale for sharper, faster OCR
            try {
                $driver = extension_loaded('imagick') ? new ImagickDriver() : new GdDriver();
                $manager = new ImageManager($driver);
                $img = $manager->decodePath($tmpPath);
                $img->greyscale()->contrast(22)->sharpen(12);
                file_put_contents($tmpPath, (string) $img->encodeUsingMediaType('image/jpeg', quality: 85));
            } catch (\Throwable) {
                // Keep original bytes if image enhancement fails
            }

            $provider = $ocrManager->resolve();
            if ($provider->getName() === 'manual') {
                return response()->json([
                    'ok' => false,
                    'error' => 'Server OCR provider is not configured.',
                ], 503);
            }

            $ocr = $provider->recognize($tmpPath, [
                'models' => ['gemini-3.5-flash-lite', 'gemini-3.6-flash', 'gemini-3.8-flash'],
                'timeout' => 18,
                'prompt' => 'Read this hospital lab sticker. Output ONLY the exact visible lines, especially the top-left Hospital No. (Username), patient name, LabNo, and BS date.',
            ]);

            if ($ocr->status === 'failed') {
                return response()->json([
                    'ok' => false,
                    'error' => $ocr->errorMessage ?: 'OCR failed on sticker image.',
                ], 502);
            }

            $parsed = LabStickerParser::parse($ocr->rawText, $validated['barcode'] ?? null);

            $reportStatus = null;
            $reportUrl = null;
            $reportMessage = null;

            if ($parsed['hos_no'] && $parsed['lab_no']) {
                $hospital = Hospital::query()
                    ->where('code', $validated['hospital_code'] ?? 'BIR')
                    ->first();

                if ($hospital) {
                    $reportUrl = $fetcher->buildUrl($hospital, $parsed['hos_no'], $parsed['lab_no'], $parsed['bs_year']);
                    if ($reportUrl) {
                        [$reportStatus, $reportMessage] = $this->checkPortalFast($reportUrl);
                    }
                }
            }

            return response()->json([
                'ok' => true,
                'hos_no' => $parsed['hos_no'],
                'patient_name' => $parsed['patient_name'],
                'lab_no' => $parsed['lab_no'],
                'bs_year' => $parsed['bs_year'],
                'report_status' => $reportStatus,
                'report_url' => $reportUrl,
                'report_message' => $reportMessage,
            ]);
        } finally {
            @unlink($tmpPath);
        }
    }

    /**
     * @return array{0: string, 1: ?string}
     */
    private function checkPortalFast(string $url): array
    {
        try {
            $response = Http::connectTimeout(5)->timeout(8)->get($url);
            if ($response->failed()) {
                return ['error', "Hospital portal returned HTTP {$response->status()}."];
            }

            $html = $response->body();
            if (preg_match('/id=["\']?reportdetail["\']?/i', $html) || preg_match('/<table\b/i', $html)) {
                return ['ready', null];
            }

            return ['unprocessed', 'This lab report still needs to be processed by the hospital. Please check again later.'];
        } catch (\Throwable) {
            return ['unknown', null];
        }
    }
}
