<?php

namespace App\Http\Controllers\Patient;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\InsuranceCompany;
use App\Models\Patient;
use App\Models\PatientInsurance;
use App\Support\JalaliDate;
use App\Support\PatientSession;
use App\Support\PersianDigits;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Throwable;

/**
 * Patient profile: view + safe update (phone and national_code are read-only),
 * notification preferences (stored in the cache — see README schema caveats)
 * and "logout all other devices" via the session epoch (no password exists).
 */
class ProfileController extends Controller
{
    public const NOTIFICATION_KEYS = [
        'sms_appointment_reminder',
        'sms_result_ready',
        'sms_status_change',
        'call_required_service',
        'sms_offers',
        'email_receipt',
    ];

    public const NOTIFICATION_DEFAULTS = [
        'sms_appointment_reminder' => true,
        'sms_result_ready' => true,
        'sms_status_change' => true,
        'call_required_service' => true,
        'sms_offers' => false,
        'email_receipt' => false,
    ];

    public function index(Request $request): View
    {
        /** @var Patient $patient */
        $patient = Auth::guard('patient')->user();

        $patientView = (object) [
            'id' => $patient->id,
            'first_name' => $patient->first_name,
            'last_name' => $patient->last_name,
            'national_code' => JalaliDate::maskNationalCode($patient->national_code),
            'phone' => JalaliDate::maskPhone($patient->phone),
            'email' => $patient->email,
            'birth_date_label' => $patient->birth_date !== null
                ? JalaliDate::label($patient->birth_date, 'Y/m/d')
                : '',
            'gender' => $patient->gender ?: 'unknown',
            'landline' => $patient->landline,
            'province' => $patient->province,
            'city' => $patient->city,
            'address' => $patient->address,
            'patient_code' => $patient->patient_code,
            'is_foreign' => (bool) ($patient->is_foreign ?? false),
            'passport_number' => $patient->passport_number,
            'phone_verified' => $patient->phone_verified_at !== null,
        ];

        $insurances = $patient->patient_insurances()
            ->with('insurance_company')
            ->orderByDesc('is_primary')
            ->orderByDesc('id')
            ->get()
            ->map(function (PatientInsurance $insurance): object {
                return (object) [
                    'id' => $insurance->id,
                    'company_name' => $insurance->insurance_company->name ?? 'بیمه',
                    'policy_number' => $insurance->policy_number,
                    'insured_person_name' => $insurance->insured_person_name,
                    'valid_until_label' => $insurance->valid_until !== null
                        ? JalaliDate::label($insurance->valid_until, 'Y/m/d')
                        : 'بدون محدودیت زمانی',
                    'is_primary' => (bool) $insurance->is_primary,
                ];
            })->values();

        $insuranceCompanies = InsuranceCompany::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name']);

        return view('patient.profile.index', [
            'patient' => $patientView,
            'insurances' => $insurances,
            'insuranceCompanies' => $insuranceCompanies,
            'notificationPreferences' => $this->notificationPreferences((int) $patient->id),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        /** @var Patient $patient */
        $patient = Auth::guard('patient')->user();

        if ($request->input('section') === 'notifications') {
            return $this->updateNotificationPreferences($request, $patient);
        }

        $isForeign = $request->boolean('is_foreign');
        $passportNumber = $this->normalizePassport($request->input('passport_number'));

        $request->merge([
            'first_name' => PersianDigits::normalizePersianText((string) $request->input('first_name', '')),
            'last_name' => PersianDigits::normalizePersianText((string) $request->input('last_name', '')),
            'province' => $this->nullableText($request->input('province')),
            'city' => $this->nullableText($request->input('city')),
            'landline' => $this->nullableLandline($request->input('landline')),
            'birth_date' => trim(PersianDigits::toLatin((string) $request->input('birth_date', ''))) ?: null,
            'is_foreign' => $isForeign ? 1 : 0,
            'passport_number' => $passportNumber,
        ]);

        $passportUnique = Rule::unique('patients', 'passport_number')->ignore($patient->id);

        $rules = [
            'first_name' => ['required', 'string', 'min:2', 'max:120', 'persian_alpha'],
            'last_name' => ['required', 'string', 'min:2', 'max:120', 'persian_alpha'],
            'email' => ['nullable', 'email', 'max:190'],
            'birth_date' => [
                'nullable',
                'string',
                'max:20',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    $message = $this->birthDateError(is_string($value) ? $value : null);

                    if ($message !== null) {
                        $fail($message);
                    }
                },
            ],
            'gender' => ['required', Rule::in(['female', 'male', 'other', 'unknown'])],
            'landline' => ['nullable', 'string', 'max:20', 'ir_phone:true'],
            'province' => ['nullable', 'string', 'max:120', 'persian_alpha'],
            'city' => ['nullable', 'string', 'max:120', 'persian_alpha'],
            'address' => ['nullable', 'string', 'max:500'],
            'is_foreign' => ['nullable', 'boolean'],
            'passport_number' => $isForeign
                ? ['required', 'string', 'min:6', 'max:20', 'regex:/^[A-Z0-9-]+$/', $passportUnique]
                : ['nullable', 'string', 'max:40', $passportUnique],
        ];

        $validated = $request->validate($rules, [
            'first_name.required' => 'نام را وارد کنید.',
            'first_name.persian_alpha' => 'نام باید فقط با حروف فارسی نوشته شود (مثلاً آرزو یا علی‌رضا).',
            'first_name.min' => 'نام حداقل ۲ حرف باشد.',
            'first_name.max' => 'نام حداکثر ۱۲۰ حرف است.',
            'last_name.required' => 'نام خانوادگی را وارد کنید.',
            'last_name.persian_alpha' => 'نام خانوادگی باید فقط با حروف فارسی نوشته شود (مثلاً رئیسی یا مؤمنی).',
            'last_name.min' => 'نام خانوادگی حداقل ۲ حرف باشد.',
            'last_name.max' => 'نام خانوادگی حداکثر ۱۲۰ حرف است.',
            'email.email' => 'قالب ایمیل معتبر نیست.',
            'gender.in' => 'جنسیت انتخاب‌شده معتبر نیست.',
            'landline.ir_phone' => 'تلفن ثابت باید ۱۱ رقم با کد استان باشد؛ نمونه: 01133032510 یا ۰۱۱۳۳۰۳۲۵۱۰.',
            'province.persian_alpha' => 'نام استان باید فقط با حروف فارسی نوشته شود.',
            'province.max' => 'نام استان حداکثر ۱۲۰ حرف است.',
            'city.persian_alpha' => 'نام شهر باید فقط با حروف فارسی نوشته شود.',
            'city.max' => 'نام شهر حداکثر ۱۲۰ حرف است.',
            'address.max' => 'نشانی حداکثر می‌تواند ۵۰۰ کاراکتر باشد.',
            'passport_number.required' => 'برای بیمار اتباع خارجی، شماره پاسپورت الزامی است.',
            'passport_number.min' => 'شماره پاسپورت حداقل ۶ کاراکتر است.',
            'passport_number.max' => 'شماره پاسپورت حداکثر ۲۰ کاراکتر است.',
            'passport_number.regex' => 'شماره پاسپورت فقط می‌تواند شامل حروف انگلیسی، ارقام و خط تیره باشد (مثلاً A1234567).',
            'passport_number.unique' => 'این شماره پاسپورت قبلاً برای پرونده دیگری ثبت شده است.',
        ]);

        $birthDate = null;

        if (($validated['birth_date'] ?? '') !== '') {
            $birthDate = $this->parseBirthDate((string) $validated['birth_date']);

            if ($birthDate === null) {
                return back()->withInput()->withErrors(['birth_date' => 'تاریخ تولد معتبر نیست؛ نمونه درست: ۱۳۸۰/۰۷/۰۷']);
            }
        }

        $oldValues = [
            'first_name' => $patient->first_name,
            'last_name' => $patient->last_name,
            'email' => $patient->email,
            'gender' => $patient->gender,
            'is_foreign' => (bool) ($patient->is_foreign ?? false),
            'passport_number' => $patient->passport_number,
        ];

        // phone, national_code and patient_code are intentionally NOT accepted from the form.
        $patient->first_name = (string) $validated['first_name'];
        $patient->last_name = (string) $validated['last_name'];
        $patient->email = $validated['email'] ?? null;
        $patient->birth_date = $birthDate !== null ? $birthDate->format('Y-m-d') : null;
        $patient->gender = (string) $validated['gender'];
        $patient->landline = $validated['landline'] ?? null;
        $patient->province = $validated['province'] ?? null;
        $patient->city = $validated['city'] ?? null;
        $patient->address = $validated['address'] ?? null;
        $patient->is_foreign = $isForeign;
        $patient->passport_number = $isForeign ? ($validated['passport_number'] ?? $passportNumber) : ($validated['passport_number'] ?? null);
        $patient->save();

        AuditLog::query()->create([
            'staff_user_id' => null,
            'patient_id' => $patient->id,
            'action' => 'patient.profile_updated',
            'auditable_type' => Patient::class,
            'auditable_id' => $patient->id,
            'ip_address' => $request->ip(),
            'user_agent' => mb_substr((string) $request->userAgent(), 0, 500),
            'old_values' => $oldValues,
            'new_values' => [
                'first_name' => $patient->first_name,
                'last_name' => $patient->last_name,
                'email' => $patient->email,
                'gender' => $patient->gender,
                'is_foreign' => (bool) $patient->is_foreign,
                'passport_number' => $patient->passport_number,
            ],
        ]);

        return redirect()->route('patient.profile.index')->with('success', 'اطلاعات فردی شما ذخیره شد.');
    }

    /**
     * DELETE /panel/sessions — logs out every other device of this patient.
     * Patients have no password, so we rotate a cached session epoch instead
     * of Auth::logoutOtherDevices().
     */
    public function destroyOtherSessions(Request $request): RedirectResponse
    {
        /** @var Patient $patient */
        $patient = Auth::guard('patient')->user();

        $epoch = PatientSession::rotateEpoch((int) $patient->id);
        $request->session()->put(PatientSession::SESSION_KEY, $epoch);
        $request->session()->regenerate();
        $request->session()->regenerateToken();

        AuditLog::query()->create([
            'staff_user_id' => null,
            'patient_id' => $patient->id,
            'action' => 'patient.sessions_revoked',
            'auditable_type' => Patient::class,
            'auditable_id' => $patient->id,
            'ip_address' => $request->ip(),
            'user_agent' => mb_substr((string) $request->userAgent(), 0, 500),
            'old_values' => null,
            'new_values' => ['scope' => 'all_other_sessions'],
        ]);

        return redirect()->route('patient.profile.index')
            ->with('success', 'از همه دستگاه‌های دیگر خارج شدید؛ فقط همین نشست فعال مانده است.');
    }

    private function nullableText(mixed $value): ?string
    {
        $normalized = PersianDigits::normalizePersianText((string) ($value ?? ''));

        return $normalized === '' ? null : $normalized;
    }

    /**
     * Normalises a foreign passport number: Latin digits, trimmed spaces, uppercase.
     */
    private function normalizePassport(mixed $value): ?string
    {
        $latin = PersianDigits::toLatin(trim((string) ($value ?? '')));
        $compact = preg_replace('/\s+/', '', $latin) ?? $latin;
        $upper = strtoupper(trim($compact));

        return $upper === '' ? null : $upper;
    }

    private function nullableLandline(mixed $value): ?string
    {
        $normalized = PersianDigits::normalizeLandline((string) ($value ?? ''));

        return $normalized === '' ? null : $normalized;
    }

    /**
     * Parse a birth date typed as Jalali (۱۳۸۰/۰۷/۰۷ or 1380-07-07) or Gregorian (2001-09-29).
     * Returns null for invalid or future dates.
     */
    private function parseBirthDate(?string $raw): ?Carbon
    {
        $value = trim(PersianDigits::toLatin((string) $raw));

        if ($value === '') {
            return null;
        }

        // Jalali date: 1380/07/07 or 1380-07-07
        if (preg_match('/^(1[2-4]\d{2})[\/\-](\d{1,2})[\/\-](\d{1,2})$/', $value, $matches) === 1) {
            $jy = (int) $matches[1];
            $jm = (int) $matches[2];
            $jd = (int) $matches[3];

            if (! $this->isValidJalaliDate($jy, $jm, $jd)) {
                return null;
            }

            $value = sprintf('%04d/%02d/%02d', $jy, $jm, $jd);
        } elseif (preg_match('/^(\d{4})[\/\-](\d{1,2})[\/\-](\d{1,2})$/', $value, $matches) === 1) {
            // Gregorian date: 2001-09-29 or 2001/09/29
            $gy = (int) $matches[1];
            $gm = (int) $matches[2];
            $gd = (int) $matches[3];

            if ($gy < 1900 || ! checkdate($gm, $gd, $gy)) {
                return null;
            }

            $value = sprintf('%04d-%02d-%02d', $gy, $gm, $gd);
        } else {
            return null;
        }

        try {
            $parsed = JalaliDate::parseInput($value);
        } catch (Throwable) {
            return null;
        }

        if (! $parsed instanceof Carbon) {
            return null;
        }

        if ((int) $parsed->format('Y') < 1900 || $parsed->isFuture()) {
            return null;
        }

        return $parsed;
    }

    private function isValidJalaliDate(int $jy, int $jm, int $jd): bool
    {
        if ($jy < 1200 || $jy > 1499 || $jm < 1 || $jm > 12 || $jd < 1) {
            return false;
        }

        if ($jm <= 6) {
            return $jd <= 31;
        }

        if ($jm <= 11) {
            return $jd <= 30;
        }

        // Esfand has 29 days, or 30 in a leap year (33-year cycle).
        $leapRemainders = [1, 5, 9, 13, 17, 22, 26, 30];

        return $jd <= (in_array($jy % 33, $leapRemainders, true) ? 30 : 29);
    }

    private function birthDateError(?string $raw): ?string
    {
        $value = trim(PersianDigits::toLatin((string) $raw));

        if ($value === '') {
            return null;
        }

        if ($this->parseBirthDate($value) !== null) {
            return null;
        }

        return 'تاریخ تولد معتبر نیست یا در آینده است؛ نمونهٔ درست: ۱۳۸۰/۰۷/۰۷ (شمسی) یا 2001-09-29 (میلادی).';
    }

    private function updateNotificationPreferences(Request $request, Patient $patient): RedirectResponse
    {
        $input = $request->input('notifications', []);
        $input = is_array($input) ? $input : [];

        $preferences = [];

        foreach (self::NOTIFICATION_KEYS as $key) {
            $value = $input[$key] ?? false;
            $preferences[$key] = ! empty($value) && $value !== '0';
        }

        Cache::forever($this->preferencesCacheKey((int) $patient->id), $preferences);

        AuditLog::query()->create([
            'staff_user_id' => null,
            'patient_id' => $patient->id,
            'action' => 'patient.notification_preferences_updated',
            'auditable_type' => Patient::class,
            'auditable_id' => $patient->id,
            'ip_address' => $request->ip(),
            'user_agent' => mb_substr((string) $request->userAgent(), 0, 500),
            'old_values' => null,
            'new_values' => $preferences,
        ]);

        return redirect()->route('patient.profile.index')->with('success', 'تنظیمات اعلان‌ها ذخیره شد.');
    }

    /**
     * @return array<string, bool>
     */
    private function notificationPreferences(int $patientId): array
    {
        $stored = Cache::get($this->preferencesCacheKey($patientId));

        if (! is_array($stored)) {
            return self::NOTIFICATION_DEFAULTS;
        }

        $preferences = [];

        foreach (self::NOTIFICATION_KEYS as $key) {
            $preferences[$key] = (bool) ($stored[$key] ?? self::NOTIFICATION_DEFAULTS[$key]);
        }

        return $preferences;
    }

    private function preferencesCacheKey(int $patientId): string
    {
        return 'patient.notification_prefs.' . $patientId;
    }
}
