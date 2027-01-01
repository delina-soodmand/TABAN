<?php

namespace App\Support;

/**
 * CSV cell + download filename sanitizers for the admin exports (I-04, F-02).
 *
 * Cell escaping (CSV formula injection / DDE):
 *   Excel / LibreOffice / Google Sheets evaluate a cell as a formula when its first
 *   non-whitespace character is one of  = + - @  (also TAB / CR are abused to start a
 *   new cell / hide the payload). Attackers also pad the payload with leading spaces,
 *   non-breaking spaces or newlines (e.g. "  =cmd|' /C calc'!A0" or "\t=1+1") so a naive
 *   first-character check misses it. We trim ALL leading whitespace (ASCII + Unicode)
 *   and check both the raw first character and the first non-whitespace character;
 *   any dangerous cell is prefixed with a single quote so spreadsheet apps treat it
 *   as plain text.
 *
 * Filename escaping (Content-Disposition header injection):
 *   Control characters (CR / LF / NUL / DEL), quotes, slashes and backslashes are
 *   stripped; anything outside a conservative ASCII safe set becomes "-", so the
 *   filename can never break out of the Content-Disposition header or add path
 *   traversal segments.
 */
final class CsvSanitizer
{
    /** Characters that make a spreadsheet treat a cell as a formula when leading. */
    private const DANGEROUS_LEADING_CHARS = ['=', '+', '-', '@', "\t", "\r", "\n"];

    /** All whitespace (including Unicode spaces / zero-width chars) that can hide a formula. */
    private const LEADING_WHITESPACE_REGEX = '/^[\s\x{00A0}\x{1680}\x{2000}-\x{200F}\x{2028}\x{2029}\x{202F}\x{205F}\x{3000}\x{FEFF}]+/u';

    public static function sanitizeCell(mixed $value): string
    {
        if ($value === null) {
            return '';
        }

        if (is_bool($value)) {
            return $value ? 'بله' : 'خیر';
        }

        $text = (string) $value;

        // Strip UTF-8 BOM / null bytes and normalise line endings inside the cell.
        $text = str_replace(["\xEF\xBB\xBF", "\0"], '', $text);
        $text = str_replace(["\r\n", "\r"], "\n", $text);

        if ($text === '') {
            return '';
        }

        $firstChar = mb_substr($text, 0, 1);
        $withoutLeadingWhitespace = self::stripLeadingWhitespace($text);
        $firstTrimmedChar = $withoutLeadingWhitespace !== '' ? mb_substr($withoutLeadingWhitespace, 0, 1) : '';

        if (
            in_array($firstChar, self::DANGEROUS_LEADING_CHARS, true)
            || in_array($firstTrimmedChar, self::DANGEROUS_LEADING_CHARS, true)
        ) {
            return "'" . $text;
        }

        return $text;
    }

    /**
     * Safe ASCII filename for Content-Disposition (never empty, always ends cleanly).
     */
    public static function sanitizeFilename(string $filename): string
    {
        // Kill control characters (CR/LF/NUL/TAB/DEL) first so nothing can split the header.
        $clean = preg_replace('/[\x00-\x1F\x7F]+/', '', $filename) ?? '';

        // Keep only the last path segment (no directory traversal) and drop quotes / slashes.
        $clean = basename(str_replace('\\', '/', $clean));

        // ASCII fallback: anything outside [A-Za-z0-9._-] becomes a single dash.
        $clean = preg_replace('/[^A-Za-z0-9._-]+/', '-', $clean) ?? '';
        $clean = preg_replace('/-{2,}/', '-', $clean) ?? '';
        $clean = trim($clean, "._- \t");

        if ($clean === '') {
            return 'export.csv';
        }

        // Never allow "." or ".." segments; cap length to stay well under filesystem limits.
        if ($clean === '.' || $clean === '..') {
            return 'export.csv';
        }

        if (strlen($clean) > 120) {
            $extension = pathinfo($clean, PATHINFO_EXTENSION);
            $base = substr($clean, 0, $extension !== '' ? 120 - strlen($extension) - 1 : 120);
            $clean = rtrim($base, '._-') . ($extension !== '' ? '.' . $extension : '');
        }

        return $clean;
    }

    private static function stripLeadingWhitespace(string $text): string
    {
        $stripped = preg_replace(self::LEADING_WHITESPACE_REGEX, '', $text);

        if ($stripped !== null) {
            return $stripped;
        }

        // Invalid UTF-8 fallback: strip ASCII whitespace only.
        return ltrim($text, " \t\n\r\0\x0B\f");
    }
}
