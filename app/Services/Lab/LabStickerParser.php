<?php

namespace App\Services\Lab;

use App\Services\Nepal\BikramSambatService;

final class LabStickerParser
{
    /**
     * Extract Hospital No (Username), Lab No, and BS Year from sticker OCR text and/or barcode value.
     *
     * @return array{hos_no: ?string, lab_no: ?string, bs_year: string}
     */
    public static function parse(?string $ocrText, ?string $barcodeValue = null): array
    {
        $text = BikramSambatService::nepaliDigitsToEnglish((string) $ocrText);

        $hosNo = null;
        if (preg_match('/(?:Hos\.?\s*No\.?|Username)\s*[:\-]?\s*(\d{5,12})/i', $text, $m)) {
            $hosNo = $m[1];
        } elseif (preg_match('/\b(\d{6,10})\s*[-–]\s*[A-Z]{2,}/i', $text, $m)) {
            $hosNo = $m[1];
        }

        $labNo = $barcodeValue ? ltrim(trim($barcodeValue), 'Nn') : null;
        if (! $labNo && preg_match('/Lab\s*No\.?\s*[:\-]?\s*(\d{4,10})/i', $text, $m)) {
            $labNo = $m[1];
        }

        $bsYear = substr((string) BikramSambatService::adToBs(now()), 0, 4);
        if (preg_match('/\b(20[789]\d)[\/\-]\d{1,2}[\/\-]\d{1,2}/', $text, $m)) {
            $bsYear = $m[1];
        }

        return [
            'hos_no' => $hosNo,
            'lab_no' => $labNo,
            'bs_year' => $bsYear,
        ];
    }
}
