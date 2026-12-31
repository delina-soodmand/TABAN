<?php

namespace App\Support;

/**
 * Money display helpers for the TABAN patient panel.
 *
 * All amounts in the database are stored in IRR (Rials); the patient-facing
 * screens show Toman (Rials / 10) with Persian digits, as described in
 * README-PATIENT.md.
 */
class Money
{
    private const PERSIAN_DIGITS = ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'];
    private const LATIN_DIGITS = ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'];

    public static function rialsToToman(float|int|string|null $rial): int
    {
        return (int) round(((float) $rial) / 10);
    }

    /**
     * e.g. 19200000 (Rial) => "۱٬۹۲۰٬۰۰۰ تومان"
     */
    public static function tomanLabel(float|int|string|null $rial, string $suffix = ' تومان'): string
    {
        return self::tomanNumberLabel($rial) . $suffix;
    }

    /**
     * e.g. 19200000 (Rial) => "۱٬۹۲۰٬۰۰۰"
     */
    public static function tomanNumberLabel(float|int|string|null $rial): string
    {
        $toman = self::rialsToToman($rial);

        return self::toPersianDigits(number_format($toman, 0, '.', '٬'));
    }

    public static function toPersianDigits(string|int|float|null $value): string
    {
        return str_replace(self::LATIN_DIGITS, self::PERSIAN_DIGITS, (string) $value);
    }

    public static function toLatinDigits(string $value): string
    {
        return str_replace(self::PERSIAN_DIGITS, self::LATIN_DIGITS, $value);
    }
}
