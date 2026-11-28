<?php

namespace App\Services\Nepal;

use Carbon\Carbon;
use Carbon\CarbonInterface;

final class BikramSambatService
{
    /**
     * Days in each Bikram Sambat month from BS 2070 to BS 2090 (extendable).
     * Reference: BS 2070-01-01 = AD 2013-04-14.
     *
     * @var array<int, list<int>>
     */
    private const array BS_MONTH_DAYS = [
        2070 => [31, 31, 31, 32, 31, 31, 29, 30, 30, 29, 30, 30],
        2071 => [31, 31, 32, 31, 31, 30, 30, 30, 29, 30, 29, 31],
        2072 => [31, 32, 31, 32, 31, 30, 30, 29, 30, 29, 30, 30],
        2073 => [31, 32, 31, 32, 31, 30, 30, 30, 29, 29, 30, 31],
        2074 => [31, 31, 31, 32, 31, 31, 30, 29, 30, 29, 30, 30],
        2075 => [31, 31, 32, 31, 31, 31, 30, 29, 30, 29, 30, 30],
        2076 => [31, 32, 31, 32, 31, 30, 30, 30, 29, 29, 30, 30],
        2077 => [31, 32, 31, 32, 31, 30, 30, 30, 29, 30, 29, 31],
        2078 => [31, 31, 31, 32, 31, 31, 30, 29, 30, 29, 30, 30],
        2079 => [31, 31, 32, 31, 31, 31, 30, 29, 30, 29, 30, 30],
        2080 => [31, 32, 31, 32, 31, 30, 30, 30, 29, 29, 30, 30],
        2081 => [31, 31, 32, 32, 31, 30, 30, 30, 29, 30, 30, 30],
        2082 => [31, 31, 32, 31, 31, 31, 30, 29, 30, 29, 30, 30],
        2083 => [31, 31, 32, 31, 31, 31, 30, 29, 30, 29, 30, 30],
        2084 => [31, 32, 31, 32, 31, 30, 30, 30, 29, 29, 30, 30],
        2085 => [31, 32, 31, 32, 31, 30, 30, 30, 29, 30, 29, 31],
        2086 => [31, 31, 31, 32, 31, 31, 30, 29, 30, 29, 30, 30],
        2087 => [31, 31, 32, 31, 31, 31, 30, 29, 30, 29, 30, 30],
        2088 => [31, 32, 31, 32, 31, 30, 30, 30, 29, 29, 30, 30],
        2089 => [31, 32, 31, 32, 31, 30, 30, 30, 29, 30, 29, 31],
        2090 => [31, 31, 31, 32, 31, 31, 30, 29, 30, 29, 30, 30],
    ];

    private const string REF_AD_DATE = '2013-04-14';
    private const int REF_BS_YEAR = 2070;

    public static function adToBs(CarbonInterface|string|null $adDate): ?string
    {
        if ($adDate === null || $adDate === '') {
            return null;
        }

        $target = $adDate instanceof CarbonInterface ? $adDate->copy()->startOfDay() : Carbon::parse($adDate)->startOfDay();
        $ref = Carbon::parse(self::REF_AD_DATE)->startOfDay();

        $daysDiff = (int) $ref->diffInDays($target, false);
        if ($daysDiff < 0) {
            // Fallback approximate offset (+56y 8m 17d) for historical dates before 2070 BS
            return $target->copy()->addYears(56)->addMonths(8)->addDays(17)->format('Y-m-d');
        }

        $remaining = $daysDiff;
        foreach (self::BS_MONTH_DAYS as $bsYear => $months) {
            foreach ($months as $monthIdx => $daysInMonth) {
                if ($remaining < $daysInMonth) {
                    $bsMonth = $monthIdx + 1;
                    $bsDay = $remaining + 1;

                    return sprintf('%04d-%02d-%02d', $bsYear, $bsMonth, $bsDay);
                }
                $remaining -= $daysInMonth;
            }
        }

        return $target->copy()->addYears(56)->addMonths(8)->addDays(17)->format('Y-m-d');
    }

    public static function bsToAd(?string $bsDate): ?Carbon
    {
        if ($bsDate === null || $bsDate === '') {
            return null;
        }

        $normalized = self::nepaliDigitsToEnglish(trim($bsDate));
        if (! preg_match('/^(\d{4})[-\/](\d{1,2})[-\/](\d{1,2})$/', $normalized, $matches)) {
            return null;
        }

        $year = (int) $matches[1];
        $month = (int) $matches[2];
        $day = (int) $matches[3];

        if ($month < 1 || $month > 12 || $day < 1 || $day > 32) {
            return null;
        }

        $ref = Carbon::parse(self::REF_AD_DATE)->startOfDay();

        if (! isset(self::BS_MONTH_DAYS[$year])) {
            return Carbon::create($year, $month, min($day, 28))->subYears(56)->subMonths(8)->subDays(17);
        }

        $totalDays = 0;
        for ($y = self::REF_BS_YEAR; $y < $year; $y++) {
            $totalDays += array_sum(self::BS_MONTH_DAYS[$y] ?? []);
        }

        for ($m = 0; $m < $month - 1; $m++) {
            $totalDays += self::BS_MONTH_DAYS[$year][$m] ?? 30;
        }

        $totalDays += ($day - 1);

        return $ref->addDays($totalDays);
    }

    public static function nepaliDigitsToEnglish(string $input): string
    {
        return str_replace(
            ['०', '१', '२', '३', '४', '५', '६', '७', '८', '९'],
            ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'],
            $input
        );
    }

    public static function formatNpr(float|string|null $amount): string
    {
        if ($amount === null || $amount === '') {
            return 'NPR 0.00';
        }

        return 'NPR ' . number_format((float) $amount, 2);
    }

    public static function normalizeNepalPhone(?string $phone): ?string
    {
        if ($phone === null || trim($phone) === '') {
            return null;
        }

        $digits = preg_replace('/[^\d+]/', '', self::nepaliDigitsToEnglish($phone));
        if ($digits === null || $digits === '') {
            return null;
        }

        if (str_starts_with($digits, '+977')) {
            return $digits;
        }

        if (str_starts_with($digits, '977') && strlen($digits) >= 12) {
            return '+' . $digits;
        }

        if (str_starts_with($digits, '0')) {
            $digits = ltrim($digits, '0');
        }

        if (strlen($digits) === 10 && str_starts_with($digits, '9')) {
            return '+977' . $digits;
        }

        if (strlen($digits) >= 7 && strlen($digits) <= 9) {
            return '+977' . $digits;
        }

        return $digits;
    }

    public static function formatDisplayDate(CarbonInterface|string|null $adDate, ?string $bsDate = null, string $calendar = 'both'): string
    {
        if ($adDate === null && $bsDate === null) {
            return '—';
        }

        $adFormatted = $adDate instanceof CarbonInterface
            ? $adDate->format('Y-m-d')
            : ($adDate ? Carbon::parse($adDate)->format('Y-m-d') : null);

        $bsFormatted = $bsDate ?: ($adDate ? self::adToBs($adDate) : null);

        return match ($calendar) {
            'bs' => $bsFormatted ? "{$bsFormatted} BS" : ($adFormatted ?? '—'),
            'ad' => $adFormatted ?? ($bsFormatted ? "{$bsFormatted} BS" : '—'),
            default => trim(($adFormatted ?? '') . ($bsFormatted ? " ({$bsFormatted} BS)" : '')),
        };
    }
}
