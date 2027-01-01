<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\InteractsWithAdminPanel;
use App\Http\Controllers\Controller;
use App\Models\ClinicSetting;
use App\Support\ClinicSettings;
use App\Support\PersianDigits;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Clinic settings (clinic_settings: key / value / type / is_public).
 *
 * Editable from this screen:
 *   clinic_name                     (string, public)
 *   online_booking_discount_percent (number, public)
 *   booking_hold_minutes            (number, private)
 *   default_currency                (string, public; TABAN stores amounts in IRR)
 *   show_service_prices_to_patients (boolean, public)  → default false (real clinic rule)
 *   payment_mode                    (string, public)   → deposit_only | full_price
 *   allow_patient_cancellation      (boolean, public)  → default false (no online cancel/refund)
 *   record_download_expiry_days     (number, public)   → default 7 days
 *   emergency_slots_per_day         (number, private)  → default 2 reception ER slots
 * Any other key that exists in the table is displayed read-only.
 */
class SettingController extends Controller
{
    use InteractsWithAdminPanel;

    /** @var array<int, string> */
    private const EDITABLE_KEYS = [
        'clinic_name',
        'online_booking_discount_percent',
        'booking_hold_minutes',
        'default_currency',
        'show_service_prices_to_patients',
        'payment_mode',
        'allow_patient_cancellation',
        'record_download_expiry_days',
        'emergency_slots_per_day',
    ];

    public function index(): View
    {
        $settings = ClinicSetting::query()
            ->orderBy('key')
            ->get()
            ->keyBy('key');

        return view('admin.pages.settings.index', array_merge([
            'settings' => $settings,
            'editableKeys' => self::EDITABLE_KEYS,
            'paymentModes' => [
                ClinicSettings::PAYMENT_MODE_DEPOSIT_ONLY => 'فقط بیعانه (بیعانهٔ رزرو نوبت — حالت واقعی کلینیک)',
                ClinicSettings::PAYMENT_MODE_FULL_PRICE => 'مبلغ کامل خدمت (حالت آزمایشی قدیمی)',
            ],
        ], $this->adminLayoutData()));
    }

    /**
     * PATCH /admin/settings
     */
    public function update(Request $request): RedirectResponse
    {
        $request->merge([
            'clinic_name' => trim((string) $request->input('clinic_name', '')),
            'online_booking_discount_percent' => trim(PersianDigits::toLatin((string) $request->input('online_booking_discount_percent', ''))),
            'booking_hold_minutes' => trim(PersianDigits::toLatin((string) $request->input('booking_hold_minutes', ''))),
            'default_currency' => strtoupper(trim(PersianDigits::toLatin((string) $request->input('default_currency', '')))),
            'show_service_prices_to_patients' => $request->boolean('show_service_prices_to_patients') ? '1' : '0',
            'allow_patient_cancellation' => $request->boolean('allow_patient_cancellation') ? '1' : '0',
            'record_download_expiry_days' => trim(PersianDigits::toLatin((string) $request->input('record_download_expiry_days', ''))) ?: null,
            'emergency_slots_per_day' => trim(PersianDigits::toLatin((string) $request->input('emergency_slots_per_day', ''))) ?: null,
            'payment_mode' => trim((string) $request->input('payment_mode', '')) ?: null,
        ]);

        $validated = $request->validate([
            'clinic_name' => ['required', 'string', 'max:190'],
            'online_booking_discount_percent' => ['required', 'numeric', 'min:0', 'max:100'],
            'booking_hold_minutes' => ['required', 'integer', 'min:1', 'max:240'],
            'default_currency' => ['required', 'string', Rule::in(['IRR'])],
            'show_service_prices_to_patients' => ['nullable', Rule::in(['0', '1'])],
            'allow_patient_cancellation' => ['nullable', Rule::in(['0', '1'])],
            'payment_mode' => ['nullable', 'string', Rule::in(['deposit_only', 'full_price'])],
            'record_download_expiry_days' => ['nullable', 'integer', 'min:1', 'max:90'],
            'emergency_slots_per_day' => ['nullable', 'integer', 'min:0', 'max:100'],
        ], [
            'clinic_name.required' => 'نام کلینیک را بنویسید.',
            'clinic_name.max' => 'نام کلینیک حداکثر ۱۹۰ کاراکتر است.',
            'online_booking_discount_percent.required' => 'درصد تخفیف رزرو آنلاین را وارد کنید.',
            'online_booking_discount_percent.numeric' => 'درصد تخفیف باید عدد باشد.',
            'online_booking_discount_percent.min' => 'درصد تخفیف نمی‌تواند منفی باشد.',
            'online_booking_discount_percent.max' => 'درصد تخفیف حداکثر ۱۰۰ است.',
            'booking_hold_minutes.required' => 'مدت نگهداری نوبت (دقیقه) را وارد کنید.',
            'booking_hold_minutes.integer' => 'مدت نگهداری نوبت باید عدد صحیح باشد.',
            'booking_hold_minutes.min' => 'مدت نگهداری نوبت حداقل ۱ دقیقه است.',
            'booking_hold_minutes.max' => 'مدت نگهداری نوبت حداکثر ۲۴۰ دقیقه است.',
            'default_currency.required' => 'واحد پول پیش‌فرض را انتخاب کنید.',
            'default_currency.in' => 'در تابان مبالغ به ریال (IRR) ذخیره می‌شوند و واحد پیش‌فرض فقط IRR است.',
            'payment_mode.in' => 'حالت پرداخت انتخاب‌شده معتبر نیست.',
            'record_download_expiry_days.integer' => 'مدت دانلود جواب‌ها باید عدد صحیح باشد.',
            'record_download_expiry_days.min' => 'مدت دانلود جواب‌ها حداقل ۱ روز است.',
            'record_download_expiry_days.max' => 'مدت دانلود جواب‌ها حداکثر ۹۰ روز است.',
            'emergency_slots_per_day.integer' => 'ظرفیت اورژانسی روزانه باید عدد صحیح باشد.',
            'emergency_slots_per_day.min' => 'ظرفیت اورژانسی روزانه نمی‌تواند منفی باشد.',
            'emergency_slots_per_day.max' => 'ظرفیت اورژانسی روزانه حداکثر ۱۰۰ است.',
        ]);

        $currentSetting = static function (string $key): ?string {
            $value = ClinicSetting::query()->where('key', $key)->value('value');

            return $value === null ? null : (string) $value;
        };

        $newValues = [
            'clinic_name' => (string) $validated['clinic_name'],
            'online_booking_discount_percent' => (string) $validated['online_booking_discount_percent'],
            'booking_hold_minutes' => (string) $validated['booking_hold_minutes'],
            'default_currency' => (string) $validated['default_currency'],
            'show_service_prices_to_patients' => $request->boolean('show_service_prices_to_patients') ? '1' : '0',
            'payment_mode' => (string) ($validated['payment_mode'] ?? $currentSetting('payment_mode') ?? ClinicSettings::PAYMENT_MODE_DEPOSIT_ONLY),
            'allow_patient_cancellation' => $request->boolean('allow_patient_cancellation') ? '1' : '0',
            'record_download_expiry_days' => isset($validated['record_download_expiry_days'])
                ? (string) $validated['record_download_expiry_days']
                : (string) ($currentSetting('record_download_expiry_days') ?? '7'),
            'emergency_slots_per_day' => isset($validated['emergency_slots_per_day'])
                ? (string) $validated['emergency_slots_per_day']
                : (string) ($currentSetting('emergency_slots_per_day') ?? '2'),
        ];

        $defaults = [
            'clinic_name' => ['type' => 'string', 'is_public' => true],
            'online_booking_discount_percent' => ['type' => 'number', 'is_public' => true],
            'booking_hold_minutes' => ['type' => 'number', 'is_public' => false],
            'default_currency' => ['type' => 'string', 'is_public' => true],
            'show_service_prices_to_patients' => ['type' => 'boolean', 'is_public' => true],
            'payment_mode' => ['type' => 'string', 'is_public' => true],
            'allow_patient_cancellation' => ['type' => 'boolean', 'is_public' => true],
            'record_download_expiry_days' => ['type' => 'number', 'is_public' => true],
            'emergency_slots_per_day' => ['type' => 'number', 'is_public' => false],
        ];

        $oldValues = [];
        $changedKeys = [];

        foreach ($newValues as $key => $value) {
            $setting = ClinicSetting::query()->where('key', $key)->first();

            if ($setting === null) {
                ClinicSetting::query()->create([
                    'key' => $key,
                    'value' => $value,
                    'type' => $defaults[$key]['type'],
                    'is_public' => $defaults[$key]['is_public'],
                ]);

                $oldValues[$key] = null;
                $changedKeys[$key] = $value;

                continue;
            }

            $oldValues[$key] = $setting->value;

            if ((string) $setting->value !== $value) {
                $setting->value = $value;
                $setting->save();
                $changedKeys[$key] = $value;
            }
        }

        // The per-request static cache in ClinicSettings must not keep stale values
        // for the rest of this request.
        ClinicSettings::flush();

        $auditable = ClinicSetting::query()->where('key', 'clinic_name')->first();

        $this->writeAuditLog(
            $request,
            'settings.updated',
            $auditable,
            null,
            $oldValues,
            $changedKeys,
        );

        return redirect()
            ->route('admin.settings.index')
            ->with('success', 'تنظیمات کلینیک ذخیره شد.');
    }
}
