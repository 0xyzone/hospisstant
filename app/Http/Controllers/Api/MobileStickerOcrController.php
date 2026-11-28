<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Lab\LabStickerParser;
use App\Services\OCR\OcrManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MobileStickerOcrController extends Controller
{
    public function __invoke(Request $request, OcrManager $ocrManager): JsonResponse
    {
        $validated = $request->validate([
            'image_base64' => ['required', 'string', 'max:3500000'],
            'barcode' => ['nullable', 'string', 'max:40'],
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
            $provider = $ocrManager->resolve();
            if ($provider->getName() === 'manual') {
                return response()->json([
                    'ok' => false,
                    'error' => 'Server OCR provider is not configured.',
                ], 503);
            }

            $ocr = $provider->recognize($tmpPath);
            if ($ocr->status === 'failed') {
                return response()->json([
                    'ok' => false,
                    'error' => $ocr->errorMessage ?: 'OCR failed on sticker image.',
                ], 502);
            }

            $parsed = LabStickerParser::parse($ocr->rawText, $validated['barcode'] ?? null);

            return response()->json([
                'ok' => true,
                'hos_no' => $parsed['hos_no'],
                'patient_name' => $parsed['patient_name'],
                'lab_no' => $parsed['lab_no'],
                'bs_year' => $parsed['bs_year'],
            ]);
        } finally {
            @unlink($tmpPath);
        }
    }
}
