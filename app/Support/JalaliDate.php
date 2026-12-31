<?php

namespace App\Support;

use Carbon\Carbon;
use Throwable;

/**
 * Jalali (Persian / Solar Hijri) date helpers.
 *
 * Display uses hekmatinasser/verta when it is available; the conversion
 * math below (Borkowski / jalaali-js algorithm) is a built-in pure-PHP
 * fallback so parsing and formatting keep working even if verta is missing
 * or throws. The same algorithm is used by public/admin/js/jalali-picker.js,
 * so what the browser picker shows and what the server stores always match.
 */
class JalaliDate
{
    /** @var array<int, int> */
    private const JALALI_BREAKS = [-61, 9, 38, 199, 426, 686, 756, 818, 1111, 1181, 1210, 1635, 2060, 2097, 2192, 2262, 2324, 2394, 2456, 3178];

    /** @var array<int, string> Saturday (0) ... Friday (6) */
    private const WEEKDAY_NAMES = ['شنبه', 'یک‌شنبه', 'دوشنبه', 'سه‌شنبه', 'چهارشنبه', 'پنج‌شنبه', 'جمعه'];

    /** @var array<int, string> */
    private const MONTH_NAMES = ['فروردین', 'اردیبهشت', 'خرداد', 'تیر', 'مرداد', 'شهریور', 'مهر', 'آبان', 'آذر', 'دی', 'بهمن', 'اسفند'];

    public static function label(Carbon|string|null $value, string $format = 'l j F Y'): string
    {
        if ($value === null || $value === '') {
            return '—';
        }

        $carbon = $value instanceof Carbon ? $value : Carbon::parse($value);

        try {
            if (function_exists('verta')) {
                return (string) verta($carbon)->format($format);
            }
        } catch (Throwable) {
            // fall through to the pure-PHP Jalali formatter
        }

        return self::formatJalaliCarbon($carbon, $format);
    }

    public static function time(Carbon|string|null $value, string $format = 'H:i'): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        $carbon = $value instanceof Carbon ? $value : Carbon::parse($value);

        return Money::toPersianDigits($carbon->format($format));
    }

    /**
     * Jalali text for a Gregorian date (e.g. "1405/10/11" for 2027-01-01).
     * Returns '' when the value is empty/invalid. Does not depend on verta.
     */
    public static function toJalaliString(Carbon|string|null $value, string $format = 'Y/m/d'): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        try {
            $carbon = $value instanceof Carbon ? $value : Carbon::parse($value);
        } catch (Throwable) {
            return '';
        }

        return self::formatJalaliCarbon($carbon, $format);
    }

    /**
     * Converts user input to Carbon. Accepts:
     *   - Jalali with / or - : 1405/10/11, 1405-10-11, 1405/1/5, ۱۴۰۵/۱۰/۱۱
     *   - Gregorian with / or - : 2027-01-01, 2027/1/1
     * Persian/Arabic digits are normalised first.
     */
    public static function parseInput(?string $value): ?Carbon
    {
        if ($value === null) {
            return null;
        }

        $value = self::normalizeDigits($value);
        $value = trim($value);

        if ($value === '') {
            return null;
        }

        $normalized = str_replace(['.', '-'], '/', $value);
        $normalized = preg_replace('/\s+/u', '', $normalized) ?? $normalized;
        $timezone = (string) config('app.timezone', 'UTC');

        // Jalali input such as 1405/10/11 or 1405-1-5
        if (preg_match('#^(1[2-4]\d{2})/(\d{1,2})/(\d{1,2})$#', $normalized, $matches) === 1) {
            $jy = (int) $matches[1];
            $jm = (int) $matches[2];
            $jd = (int) $matches[3];

            if (! self::isValidJalaliDate($jy, $jm, $jd)) {
                return null;
            }

            [$gy, $gm, $gd] = self::jalaliToGregorian($jy, $jm, $jd);

            try {
                return Carbon::create($gy, $gm, $gd, 0, 0, 0, $timezone)->startOfDay();
            } catch (Throwable) {
                return null;
            }
        }

        // Gregorian YYYY/MM/DD (after the separator normalisation above)
        if (preg_match('#^(\d{4})/(\d{1,2})/(\d{1,2})$#', $normalized, $matches) === 1) {
            $gy = (int) $matches[1];
            $gm = (int) $matches[2];
            $gd = (int) $matches[3];

            if (! checkdate($gm, $gd, $gy)) {
                return null;
            }

            try {
                return Carbon::create($gy, $gm, $gd, 0, 0, 0, $timezone)->startOfDay();
            } catch (Throwable) {
                return null;
            }
        }

        try {
            return Carbon::parse(str_replace('/', '-', $normalized));
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * True when the input looks like a Jalali date (year 12xx..14xx).
     */
    public static function looksLikeJalali(?string $value): bool
    {
        $normalized = self::normalizeDigits((string) $value);

        return preg_match('#^\s*1[2-4]\d{2}\s*[/\-.]\s*\d{1,2}\s*[/\-.]\s*\d{1,2}\s*$#', $normalized) === 1;
    }

    public static function isValidJalaliDate(int $jy, int $jm, int $jd): bool
    {
        if ($jy < 1200 || $jy > 1499) {
            return false;
        }

        if ($jm < 1 || $jm > 12) {
            return false;
        }

        return $jd >= 1 && $jd <= self::jalaliMonthLength($jy, $jm);
    }

    public static function isLeapJalaliYear(int $jy): bool
    {
        return self::jalCal($jy, false)['leap'] === 0;
    }

    public static function jalaliMonthLength(int $jy, int $jm): int
    {
        if ($jm <= 6) {
            return 31;
        }

        if ($jm <= 11) {
            return 30;
        }

        return self::isLeapJalaliYear($jy) ? 30 : 29;
    }

    /**
     * @return array{0: int, 1: int, 2: int} [gregorian year, month, day]
     */
    public static function jalaliToGregorian(int $jy, int $jm, int $jd): array
    {
        $g = self::d2g(self::j2d($jy, $jm, $jd));

        return [$g['gy'], $g['gm'], $g['gd']];
    }

    /**
     * @return array{0: int, 1: int, 2: int} [jalali year, month, day]
     */
    public static function gregorianToJalali(int $gy, int $gm, int $gd): array
    {
        $j = self::d2j(self::g2d($gy, $gm, $gd));

        return [$j['jy'], $j['jm'], $j['jd']];
    }

    public static function maskPhone(?string $phone): string
    {
        $digits = preg_replace('/\D+/', '', (string) $phone) ?? '';

        if ($digits === '') {
            return '—';
        }

        if (strlen($digits) < 7) {
            return $digits;
        }

        return substr($digits, 0, 4) . '•••' . substr($digits, -4);
    }

    public static function maskNationalCode(?string $code): string
    {
        $digits = preg_replace('/\D+/', '', (string) $code) ?? '';

        if ($digits === '') {
            return '—';
        }

        if (strlen($digits) <= 6) {
            return substr($digits, 0, 2) . '••••' . substr($digits, -1);
        }

        return substr($digits, 0, 4) . '••••' . substr($digits, -2);
    }

    // ---------------------------------------------------------------------
    // Pure-PHP Jalali <-> Gregorian conversion (Borkowski / jalaali-js)
    // ---------------------------------------------------------------------

    /**
     * @return array{leap: int, gy: int, march: int}
     */
    private static function jalCal(int $jy, bool $withoutLeap = false): array
    {
        $breaks = self::JALALI_BREAKS;
        $bl = count($breaks);
        $gy = $jy + 621;
        $leapJ = -14;
        $jp = $breaks[0];
        $jm = 0;
        $jump = 0;
        $leap = 0;

        if ($jy < $jp || $jy >= $breaks[$bl - 1]) {
            throw new \InvalidArgumentException('Invalid Jalali year ' . $jy);
        }

        for ($i = 1; $i < $bl; $i++) {
            $jm = $breaks[$i];
            $jump = $jm - $jp;

            if ($jy < $jm) {
                break;
            }

            $leapJ = $leapJ + intdiv($jump, 33) * 8 + intdiv(self::jmod($jump, 33), 4);
            $jp = $jm;
        }

        $n = $jy - $jp;
        $leapJ = $leapJ + intdiv($n, 33) * 8 + intdiv(self::jmod($n, 33) + 3, 4);

        if (self::jmod($jump, 33) === 4 && $jump - $n === 4) {
            $leapJ += 1;
        }

        $leapG = intdiv($gy, 4) - intdiv((intdiv($gy, 100) + 1) * 3, 4) - 150;
        $march = 20 + $leapJ - $leapG;

        if (! $withoutLeap) {
            if ($jump - $n < 6) {
                $n = $n - $jump + intdiv($jump + 4, 33) * 33;
            }

            $leap = self::jmod(self::jmod($n + 1, 33) - 1, 4);

            if ($leap === -1) {
                $leap = 4;
            }
        }

        return ['leap' => $leap, 'gy' => $gy, 'march' => $march];
    }

    private static function g2d(int $gy, int $gm, int $gd): int
    {
        $d = intdiv(($gy + intdiv($gm - 8, 6) + 100100) * 1461, 4) + intdiv(153 * self::jmod($gm + 9, 12) + 2, 5) + $gd - 34840408;
        $d = $d - intdiv(intdiv($gy + 100100 + intdiv($gm - 8, 6), 100) * 3, 4) + 752;

        return $d;
    }

    /**
     * @return array{gy: int, gm: int, gd: int}
     */
    private static function d2g(int $jdn): array
    {
        $j = 4 * $jdn + 139361631;
        $j = $j + intdiv(intdiv(4 * $jdn + 183187720, 146097) * 3, 4) * 4 - 3908;
        $i = intdiv(self::jmod($j, 1461), 4) * 5 + 308;
        $gd = intdiv(self::jmod($i, 153), 5) + 1;
        $gm = self::jmod(intdiv($i, 153), 12) + 1;
        $gy = intdiv($j, 1461) - 100100 + intdiv(8 - $gm, 6);

        return ['gy' => $gy, 'gm' => $gm, 'gd' => $gd];
    }

    private static function j2d(int $jy, int $jm, int $jd): int
    {
        $r = self::jalCal($jy, true);

        return self::g2d($r['gy'], 3, $r['march']) + ($jm - 1) * 31 - intdiv($jm, 7) * ($jm - 7) + $jd - 1;
    }

    /**
     * @return array{jy: int, jm: int, jd: int}
     */
    private static function d2j(int $jdn): array
    {
        $gy = self::d2g($jdn)['gy'];
        $jy = $gy - 621;
        $r = self::jalCal($jy, false);
        $jdn1f = self::g2d($gy, 3, $r['march']);
        $k = $jdn - $jdn1f;

        if ($k >= 0) {
            if ($k <= 185) {
                $jm = 1 + intdiv($k, 31);
                $jd = self::jmod($k, 31) + 1;

                return ['jy' => $jy, 'jm' => $jm, 'jd' => $jd];
            }

            $k -= 186;
        } else {
            $jy -= 1;
            $k += 179;

            if ($r['leap'] === 1) {
                $k += 1;
            }
        }

        $jm = 7 + intdiv($k, 30);
        $jd = self::jmod($k, 30) + 1;

        return ['jy' => $jy, 'jm' => $jm, 'jd' => $jd];
    }

    /**
     * Remainder that keeps the sign of the dividend (same as JS jmod).
     */
    private static function jmod(int $a, int $b): int
    {
        return $a - intdiv($a, $b) * $b;
    }

    private static function formatJalaliCarbon(Carbon $carbon, string $format): string
    {
        try {
            [$jy, $jm, $jd] = self::gregorianToJalali((int) $carbon->format('Y'), (int) $carbon->format('n'), (int) $carbon->format('j'));
        } catch (Throwable) {
            return $carbon->format('Y-m-d');
        }

        // Saturday = 0 ... Friday = 6 (Carbon dayOfWeek: Sunday = 0 ... Saturday = 6)
        $weekdayIndex = ((int) $carbon->dayOfWeek + 1) % 7;
        $map = [
            'Y' => (string) $jy,
            'y' => substr((string) $jy, -2),
            'm' => sprintf('%02d', $jm),
            'n' => (string) $jm,
            'd' => sprintf('%02d', $jd),
            'j' => (string) $jd,
            'l' => self::WEEKDAY_NAMES[$weekdayIndex],
            'F' => self::MONTH_NAMES[$jm - 1],
            'M' => self::MONTH_NAMES[$jm - 1],
            'H' => $carbon->format('H'),
            'i' => $carbon->format('i'),
            's' => $carbon->format('s'),
        ];

        $out = '';
        $length = strlen($format);

        for ($i = 0; $i < $length; $i++) {
            $char = $format[$i];
            $out .= $map[$char] ?? $char;
        }

        return $out;
    }

    private static function normalizeDigits(string $value): string
    {
        $latin = PersianDigits::toLatin($value);
        $arabic = ['٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩'];
        $western = ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'];

        return str_replace($arabic, $western, $latin);
    }
}
