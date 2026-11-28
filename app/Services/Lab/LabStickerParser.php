<?php

namespace App\Services\Lab;

use App\Services\Nepal\BikramSambatService;

final class LabStickerParser
{
    /**
     * Extract Hospital No (Username), Lab No, and BS Year from sticker OCR text and/or barcode value.
     * Tolerates thermal printer artifacts (e.g., "8:2167118 - NABIN LAL", spaces, or missing hyphen).
     *
     * @return array{hos_no: ?string, lab_no: ?string, bs_year: string}
     */
    public static function parse(?string $ocrText, ?string $barcodeValue = null): array
    {
        $text = BikramSambatService::nepaliDigitsToEnglish((string) $ocrText);

        $labNo = $barcodeValue ? ltrim(trim($barcodeValue), 'Nn') : null;
        if (! $labNo && preg_match('/Lab\s*No\.?\s*[:\-]?\s*(\d{4,10})/i', $text, $m)) {
            $labNo = $m[1];
        }

        $hosNo = self::extractHosNo($text, $labNo);
        $patientName = self::extractPatientName($text);

        $currentBsYear = (int) substr((string) BikramSambatService::adToBs(now()), 0, 4);
        $bsYear = (string) $currentBsYear;
        if (preg_match('/\b(20[789]\d)[\/\-]\d{1,2}[\/\-]\d{1,2}/', $text, $m)) {
            $parsedYear = (int) $m[1];
            if ($parsedYear >= 2070 && $parsedYear <= $currentBsYear + 1) {
                $bsYear = (string) $parsedYear;
            }
        }

        return [
            'hos_no' => $hosNo,
            'patient_name' => $patientName,
            'lab_no' => $labNo,
            'bs_year' => $bsYear,
        ];
    }

    private static function extractPatientName(string $text): ?string
    {
        if (preg_match('/[0-9][0-9\s:.\-]{5,13}[0-9]\s*[-–—]?\s*([A-Z][A-Z \.]{3,45})/i', $text, $m)) {
            return trim((string) preg_replace('/\s+\d{1,3}\s*Y.*$/i', '', $m[1]));
        }

        return null;
    }

    private static function extractHosNo(string $text, ?string $labNo): ?string
    {
        if (preg_match('/(?:Hos\.?\s*No\.?|Username)\s*[:\-]?\s*([0-9][0-9\s:.\-]{4,14}\d)/i', $text, $m)) {
            $digits = preg_replace('/\D/', '', $m[1]) ?? '';
            if (strlen($digits) >= 6 && strlen($digits) <= 12 && $digits !== $labNo) {
                return $digits;
            }
        }

        // Match thermal sticker header: "82167118 - NABIN LAL..." or "8:2167118 NABIN..."
        $lines = preg_split('/\r\n|\r|\n/', $text) ?: [];
        foreach ($lines as $line) {
            if (preg_match('/^\s*Lab\s*No/i', $line)) {
                continue;
            }
            if (preg_match('/([0-9][0-9\s:.\-]{5,13}[0-9])\s*[-–—]?\s*[A-Z]{3,}/i', $line, $m)) {
                $digits = preg_replace('/\D/', '', $m[1]) ?? '';
                if (strlen($digits) >= 6 && strlen($digits) <= 12 && $digits !== $labNo) {
                    return $digits;
                }
            }
        }

        // Fallback: any 7-10 digit number not matching LabNo or date/time
        if (preg_match_all('/\b(\d{7,10})\b/', $text, $matches)) {
            foreach ($matches[1] as $candidate) {
                if ($candidate !== $labNo) {
                    return $candidate;
                }
            }
        }

        return null;
    }
}
