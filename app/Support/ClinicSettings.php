<?php

namespace App\Support;

use App\Models\ClinicSetting;
use Throwable;

/**
 * Safe, read-only access to the real TABAN clinic rules stored in clinic_settings.
 *
 * Every method has a hard-coded fallback matching the clinic's handwritten answer
 * sheet, so the panel keeps working even before `ClinicSettingSeeder` has been run
 * or when a key has not been inserted yet.
 *
 * Keys owned by this class:
 *   - show_service_prices_to_patients (boolean, default false)  → deposit-only public face
 *   - payment_mode                    (string, default deposit_only)
 *   - allow_patient_cancellation      (boolean, default false)  → no online cancel/refund
 *   - record_download_expiry_days     (integer, default 7)      → 7-day download window
 *   - emergency_slots_per_day         (integer, default 2)      → reception ER capacity
 *   - his_vendor                      (string, default Mehr (HIS / PACS / RIS))
 *   - free_support_months             (integer, default 3)
 *
 * Values are cached statically for the current PHP request only. Admin changes take
 * effect on the next request without any cache invalidation needed.
 */
class ClinicSettings
{
    public const PAYMENT_MODE_DEPOSIT_ONLY = 'deposit_only';
    public const PAYMENT_MODE_FULL_PRICE = 'full_price';

    public const DEFAULT_CLINIC_PHONE = '01133032510';

    /** @var array<string, string|null> */
    private static array $cache = [];

    /**
     * Raw string value of a setting, or null when the key does not exist.
     */
    public static function raw(string $key): ?string
    {
        if (array_key_exists($key, self::$cache)) {
            return self::$cache[$key];
        }

        try {
            $value = ClinicSetting::query()->where('key', $key)->value('value');
        } catch (Throwable) {
            $value = null;
        }

        self::$cache[$key] = $value === null ? null : (string) $value;

        return self::$cache[$key];
    }

    /**
     * Forget the per-request cache (useful in tests or after a settings update).
     */
    public static function flush(): void
    {
        self::$cache = [];
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        $value = self::raw($key);

        return $value === null || $value === '' ? $default : $value;
    }

    public static function bool(string $key, bool $default = false): bool
    {
        $value = self::raw($key);

        if ($value === null || trim($value) === '') {
            return $default;
        }

        $normalized = mb_strtolower(trim($value));

        return in_array($normalized, ['1', 'true', 'yes', 'on', 'بله'], true);
    }

    public static function int(string $key, int $default): int
    {
        $value = self::raw($key);

        if ($value === null || ! is_numeric(trim($value))) {
            return $default;
        }

        return (int) $value;
    }

    public static function showServicePrices(): bool
    {
        return self::bool('show_service_prices_to_patients', false);
    }

    public static function paymentMode(): string
    {
        $mode = (string) self::get('payment_mode', self::PAYMENT_MODE_DEPOSIT_ONLY);

        return in_array($mode, [self::PAYMENT_MODE_DEPOSIT_ONLY, self::PAYMENT_MODE_FULL_PRICE], true)
            ? $mode
            : self::PAYMENT_MODE_DEPOSIT_ONLY;
    }

    /**
     * True when online bookings should only charge services.deposit_amount and
     * must not apply or advertise the online-booking discount.
     */
    public static function isDepositOnly(): bool
    {
        return self::paymentMode() === self::PAYMENT_MODE_DEPOSIT_ONLY;
    }

    /**
     * True when full service prices / discounts may be shown on patient-facing screens.
     */
    public static function canShowPricesToPatients(): bool
    {
        return self::showServicePrices();
    }

    public static function allowPatientCancellation(): bool
    {
        return self::bool('allow_patient_cancellation', false);
    }

    public static function recordDownloadExpiryDays(): int
    {
        $days = self::int('record_download_expiry_days', 7);

        return $days >= 1 && $days <= 90 ? $days : 7;
    }

    public static function emergencySlotsPerDay(): int
    {
        $slots = self::int('emergency_slots_per_day', 2);

        return $slots >= 0 && $slots <= 100 ? $slots : 2;
    }

    public static function clinicPhone(): string
    {
        $phone = trim((string) self::get('clinic_phone', self::DEFAULT_CLINIC_PHONE));

        return $phone !== '' ? $phone : self::DEFAULT_CLINIC_PHONE;
    }

    public static function clinicPhonePersian(): string
    {
        return PersianDigits::toPersian(self::clinicPhone());
    }

    public static function clinicPhoneTel(): string
    {
        $digits = preg_replace('/\D+/', '', self::clinicPhone()) ?? self::DEFAULT_CLINIC_PHONE;

        if (str_starts_with($digits, '0')) {
            $digits = '98' . substr($digits, 1);
        }

        return '+' . $digits;
    }
}
