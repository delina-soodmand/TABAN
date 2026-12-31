<?php

namespace App\Support;

/**
 * Small helpers for normalising Persian/Arabic text and digits typed by
 * clinic staff and patients.
 *
 * Iranian keyboards produce ۰-۹ and Arabic keyboards produce ٠-٩; the
 * database stores phone numbers and national codes with Latin digits.
 * Names are normalised to Persian letters (ي/ك → ی/ک) and phone numbers are
 * converted to the canonical 09xxxxxxxxx / 0xxxxxxxxxx form before validation
 * with sadegh19b/laravel-persian-validation v2.1 rules.
 */
class PersianDigits
{
    private const PERSIAN = ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'];
    private const ARABIC = ['٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩'];
    private const LATIN = ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'];

    /** Invisible characters (bidi marks and ZWNJ/ZWNJ-like) that break phone/date patterns. */
    private const INVISIBLE_PATTERN = '/[\x{200B}-\x{200F}\x{202A}-\x{202E}\x{2066}-\x{2069}\x{FEFF}]/u';

    /** Bidi control characters only; ZWNJ (U+200C) is preserved inside Persian names. */
    private const BIDI_PATTERN = '/[\x{200E}\x{200F}\x{202A}-\x{202E}\x{2066}-\x{2069}\x{FEFF}]/u';

    /** Arabic yeh/kaf forms and the kashida (tatweel) that Persian names may contain. */
    private const ARABIC_LETTERS = ['ي', 'ى', 'ك', 'ـ'];
    private const PERSIAN_LETTERS = ['ی', 'ی', 'ک', ''];

    /** Whitespace including NBSP and Unicode spaces (ZWNJ U+200C is NOT whitespace here). */
    private const WHITESPACE_PATTERN = '/[\s\x{00A0}\x{2000}-\x{200A}\x{2028}\x{2029}\x{202F}\x{205F}\x{3000}]+/u';

    /**
     * Convert Persian/Arabic digits to Latin digits (everything else untouched).
     */
    public static function toLatin(string $value): string
    {
        return str_replace(
            array_merge(self::PERSIAN, self::ARABIC),
            array_merge(self::LATIN, self::LATIN),
            $value
        );
    }

    /**
     * Convert Latin digits to Persian digits (everything else untouched).
     */
    public static function toPersian(string $value): string
    {
        return str_replace(self::LATIN, self::PERSIAN, $value);
    }

    /**
     * Normalise a staff/patient mobile number to the canonical 09xxxxxxxxx form:
     *   - Persian/Arabic digits to Latin, invisible bidi marks removed
     *   - spaces, dashes, dots and parentheses removed
     *   - +98 / 0098 / 98 prefixes (and 10-digit 9xxxxxxxxx) become 0xxxxxxxxxx
     */
    public static function normalizePhone(string $value): string
    {
        $value = self::stripInvisible($value);
        $value = trim(self::toLatin($value));
        $value = preg_replace('/[\s\-\(\)\.]+/u', '', $value) ?? $value;

        if (str_starts_with($value, '+98')) {
            $value = '0' . substr($value, 3);
        } elseif (str_starts_with($value, '0098')) {
            $value = '0' . substr($value, 4);
        } elseif (str_starts_with($value, '98') && strlen($value) === 12) {
            $value = '0' . substr($value, 2);
        } elseif (strlen($value) === 10 && str_starts_with($value, '9')) {
            $value = '0' . $value;
        }

        return self::collapseLeadingZero($value);
    }

    /**
     * Normalise an Iranian landline number to 0 + area code + 8 digits (e.g. 01133032510):
     *   - Persian/Arabic digits to Latin, invisible bidi marks removed
     *   - spaces, dashes, dots and parentheses removed
     *   - +98 / 0098 / 98 prefixes become a single leading 0
     */
    public static function normalizeLandline(string $value): string
    {
        $value = self::stripInvisible($value);
        $value = trim(self::toLatin($value));
        $value = preg_replace('/[\s\-\(\)\.]+/u', '', $value) ?? $value;

        if (str_starts_with($value, '+98')) {
            $value = '0' . substr($value, 3);
        } elseif (str_starts_with($value, '0098')) {
            $value = '0' . substr($value, 4);
        } elseif (str_starts_with($value, '98') && strlen($value) === 12) {
            $value = '0' . substr($value, 2);
        }

        return self::collapseLeadingZero($value);
    }

    /**
     * Keep only Latin digits (after converting Persian/Arabic digits).
     * Ideal for national_code and postal_code.
     */
    public static function normalizeDigitsOnly(string $value): string
    {
        return preg_replace('/\D+/u', '', self::toLatin($value)) ?? '';
    }

    /**
     * Normalise Persian user-entered names (first name, last name, city, province):
     *   - Arabic ي / ى / ك → Persian ی / ک
     *   - kashida (ـ) and invisible bidi marks removed
     *   - repeated whitespace collapsed to one space and trimmed
     *   - ZWNJ (نیم‌فاصله) and Persian letters آ / أ / إ / ؤ / ئ / ء are preserved
     */
    public static function normalizePersianText(string $value): string
    {
        $value = preg_replace(self::BIDI_PATTERN, '', $value) ?? $value;
        $value = str_replace(self::ARABIC_LETTERS, self::PERSIAN_LETTERS, $value);
        $value = preg_replace(self::WHITESPACE_PATTERN, ' ', $value) ?? $value;

        return trim($value);
    }

    private static function stripInvisible(string $value): string
    {
        return preg_replace(self::INVISIBLE_PATTERN, '', $value) ?? $value;
    }

    private static function collapseLeadingZero(string $value): string
    {
        if (str_starts_with($value, '0')) {
            return '0' . ltrim($value, '0');
        }

        return $value;
    }
}
