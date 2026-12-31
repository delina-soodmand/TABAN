<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\InteractsWithAdminPanel;
use App\Http\Controllers\Controller;
use App\Models\ClinicSetting;
use App\Support\PersianDigits;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Clinic settings (clinic_settings: key / value / type / is_public).
 *
 * The four settings seeded by ClinicSettingSeeder are editable here:
 *   clinic_name                    (string, public)
 *   online_booking_discount_percent (number, public)
 *   booking_hold_minutes           (number, private)
 *   default_currency               (string, public; TABAN stores amounts in IRR)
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
        ]);

        $validated = $request->validate([
            'clinic_name' => ['required', 'string', 'max:190'],
            'online_booking_discount_percent' => ['required', 'numeric', 'min:0', 'max:100'],
            'booking_hold_minutes' => ['required', 'integer', 'min:1', 'max:240'],
            'default_currency' => ['required', 'string', Rule::in(['IRR'])],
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
        ]);

        $newValues = [
            'clinic_name' => (string) $validated['clinic_name'],
            'online_booking_discount_percent' => (string) $validated['online_booking_discount_percent'],
            'booking_hold_minutes' => (string) $validated['booking_hold_minutes'],
            'default_currency' => (string) $validated['default_currency'],
        ];

        $defaults = [
            'clinic_name' => ['type' => 'string', 'is_public' => true],
            'online_booking_discount_percent' => ['type' => 'number', 'is_public' => true],
            'booking_hold_minutes' => ['type' => 'number', 'is_public' => false],
            'default_currency' => ['type' => 'string', 'is_public' => true],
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
