<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\InteractsWithAdminPanel;
use App\Http\Controllers\Controller;
use App\Models\Patient;
use App\Support\JalaliDate;
use App\Support\PersianDigits;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Throwable;

/**
 * Patients of the imaging clinic (table: patients).
 *
 * Schema notes (verified against the real migrations):
 *   - patients has NO password and NO remember_token column.
 *   - patients.phone is indexed but NOT unique (families share one phone);
 *     creating a second patient with the same phone is allowed and only a
 *     soft session warning is shown.
 *   - patients.national_code and patients.patient_code are nullable + unique.
 *   - patients.phone_verified_at is set by the patient OTP flow (not here).
 */
class PatientController extends Controller
{
    use InteractsWithAdminPanel;

    /** @var array<int, string> */
    private const GENDERS = ['female', 'male', 'other', 'unknown'];

    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));
        $gender = trim((string) $request->query('gender', ''));

        if (! in_array($gender, self::GENDERS, true)) {
            $gender = '';
        }

        $query = Patient::query()->withCount(['appointments', 'medical_records']);

        if ($gender !== '') {
            $query->where('gender', $gender);
        }

        if ($search !== '') {
            $terms = $this->searchTerms($search);

            foreach ($terms as $term) {
                $like = '%' . $term . '%';

                $query->where(function (EloquentBuilder $q) use ($like): void {
                    $q->where('first_name', 'like', $like)
                        ->orWhere('last_name', 'like', $like)
                        ->orWhere('phone', 'like', $like)
                        ->orWhere('national_code', 'like', $like)
                        ->orWhere('passport_number', 'like', $like)
                        ->orWhere('patient_code', 'like', $like)
                        ->orWhere('email', 'like', $like);
                });
            }
        }

        $patients = $query
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        return view('admin.pages.patients.index', array_merge([
            'patients' => $patients,
            'genders' => $this->genderLabels(),
            'search' => $search,
            'gender' => $gender,
        ], $this->adminLayoutData()));
    }

    public function create(): View
    {
        return view('admin.pages.patients.create', array_merge([
            'patient' => new Patient(),
            'genders' => $this->genderLabels(),
        ], $this->adminLayoutData()));
    }

    public function store(Request $request): RedirectResponse
    {
        $this->normalizeInput($request);
        $data = $this->validated($request);

        $fields = $this->fillableFields($data);
        $fields['created_by_staff_user_id'] = auth('staff')->id();

        $patient = Patient::query()->create($fields);

        $this->writeAuditLog(
            $request,
            'patient.created',
            $patient,
            (int) $patient->getKey(),
            [],
            $fields,
        );

        // patients.phone is NOT unique (shared family phones). Warn softly only.
        $duplicates = Patient::query()
            ->where('phone', $patient->phone)
            ->where('id', '!=', $patient->id)
            ->count();

        $redirect = redirect()
            ->route('admin.patients.show', $patient)
            ->with('success', 'پرونده بیمار با موفقیت ثبت شد.');

        if ($duplicates > 0) {
            $redirect->with(
                'warning',
                'شماره موبایل «' . $patient->phone . '» روی ' . $duplicates . ' پروندهٔ دیگر هم ثبت است (مثلاً شمارهٔ مشترک خانواده). این شماره یکتا نیست و مشکلی برای ثبت ایجاد نکرد.'
            );
        }

        return $redirect;
    }

    public function show(Patient $patient): View
    {
        $appointments = $patient->appointments()
            ->with([
                'service' => static fn ($q) => $q->withTrashed(),
                'doctor_profile.staff_user',
                'clinic_branch',
                'device' => static fn ($q) => $q->withTrashed(),
            ])
            ->orderByDesc('starts_at')
            ->limit(10)
            ->get();

        $records = $patient->medical_records()
            ->withCount('medical_record_files')
            ->with('published_by_staff_user')
            ->orderByDesc('id')
            ->limit(10)
            ->get();

        $insurances = $patient->patient_insurances()
            ->with('insurance_company')
            ->orderByDesc('is_primary')
            ->orderByDesc('id')
            ->get();

        $appointmentsCount = $patient->appointments()->count();
        $recordsCount = $patient->medical_records()->count();

        return view('admin.pages.patients.show', array_merge([
            'patient' => $patient,
            'appointments' => $appointments,
            'records' => $records,
            'insurances' => $insurances,
            'appointmentsCount' => $appointmentsCount,
            'recordsCount' => $recordsCount,
            'genders' => $this->genderLabels(),
        ], $this->adminLayoutData()));
    }

    public function edit(Patient $patient): View
    {
        return view('admin.pages.patients.edit', array_merge([
            'patient' => $patient,
            'genders' => $this->genderLabels(),
        ], $this->adminLayoutData()));
    }

    public function update(Request $request, Patient $patient): RedirectResponse
    {
        $this->normalizeInput($request);
        $data = $this->validated($request, $patient);

        $fields = $this->fillableFields($data);

        $old = $patient->only(array_keys($fields));
        $patient->fill($fields)->save();
        $new = $patient->only(array_keys($fields));

        $this->writeAuditLog(
            $request,
            'patient.updated',
            $patient,
            (int) $patient->getKey(),
            $old,
            $new,
        );

        return redirect()
            ->route('admin.patients.show', $patient)
            ->with('success', 'اطلاعات بیمار به‌روزرسانی شد.');
    }

    /**
     * Normalise Persian text, digits, phone numbers and codes BEFORE validation, so the
     * v2.1 sadegh19b/laravel-persian-validation rules (persian_alpha, ir_mobile:zero,
     * ir_phone:true, ir_national_id) receive clean Latin/Persian input.
     */
    private function normalizeInput(Request $request): void
    {
        $phone = PersianDigits::normalizePhone((string) $request->input('phone', ''));
        $landline = PersianDigits::normalizeLandline((string) $request->input('landline', ''));
        $nationalCode = PersianDigits::normalizeDigitsOnly((string) $request->input('national_code', ''));
        $isForeign = $request->boolean('is_foreign');
        $passportRaw = PersianDigits::toLatin(trim((string) $request->input('passport_number', '')));
        $passportNumber = strtoupper(trim(preg_replace('/\s+/', '', $passportRaw) ?? $passportRaw));

        // Foreign nationals have no Iranian national code; the national code is
        // ignored/cleared when is_foreign is checked and passport_number is used.
        if ($isForeign) {
            $nationalCode = '';
        }

        // Iranian national codes that lost their leading zero(s) are padded back to 10 digits
        // (the same convenience ir_national_id applies), so the stored value and unique rule match.
        if (strlen($nationalCode) >= 8 && strlen($nationalCode) < 10) {
            $nationalCode = str_pad($nationalCode, 10, '0', STR_PAD_LEFT);
        }

        $birthDate = trim(PersianDigits::toLatin((string) $request->input('birth_date', '')));
        $patientCode = trim(PersianDigits::toLatin((string) $request->input('patient_code', '')));
        $email = trim((string) $request->input('email', ''));

        $request->merge([
            'first_name' => PersianDigits::normalizePersianText((string) $request->input('first_name', '')),
            'last_name' => PersianDigits::normalizePersianText((string) $request->input('last_name', '')),
            'province' => $this->nullableText($request->input('province')),
            'city' => $this->nullableText($request->input('city')),
            'phone' => $phone,
            'landline' => $landline === '' ? null : $landline,
            'national_code' => $nationalCode === '' ? null : $nationalCode,
            'is_foreign' => $isForeign ? 1 : 0,
            'passport_number' => $passportNumber === '' ? null : $passportNumber,
            'birth_date' => $birthDate === '' ? null : $birthDate,
            'patient_code' => $patientCode === '' ? null : $patientCode,
            'email' => $email === '' ? null : $email,
        ]);
    }

    private function nullableText(mixed $value): ?string
    {
        $normalized = PersianDigits::normalizePersianText((string) ($value ?? ''));

        return $normalized === '' ? null : $normalized;
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?Patient $patient = null): array
    {
        $isForeign = $request->boolean('is_foreign');

        $nationalUnique = Rule::unique('patients', 'national_code');
        $passportUnique = Rule::unique('patients', 'passport_number');
        $patientCodeUnique = Rule::unique('patients', 'patient_code');

        if ($patient !== null) {
            $nationalUnique->ignore($patient->id);
            $passportUnique->ignore($patient->id);
            $patientCodeUnique->ignore($patient->id);
        }

        $nationalRules = ['nullable', 'string', 'max:20'];

        if (! $isForeign) {
            // Iranian patients keep the strict 10-digit national ID rule.
            $nationalRules[] = 'ir_national_id';
            $nationalRules[] = function (string $attribute, mixed $value, \Closure $fail): void {
                // The package's checksum alone accepts all-identical digits (e.g. 1111111111);
                // such placeholder codes are never real national IDs.
                if (is_string($value) && preg_match('/^(\d)\1{9}$/', $value) === 1) {
                    $fail('کد ملی واردشده معتبر نیست؛ کدهای تکراری مثل ۱۱۱۱۱۱۱۱۱۱ پذیرفته نمی‌شوند.');
                }
            };
        }

        $nationalRules[] = $nationalUnique;

        $passportRules = $isForeign
            ? ['required', 'string', 'min:6', 'max:20', 'regex:/^[A-Z0-9-]+$/', $passportUnique]
            : ['nullable', 'string', 'max:40', $passportUnique];

        $data = $request->validate([
            'first_name' => ['required', 'string', 'min:2', 'max:120', 'persian_alpha'],
            'last_name' => ['required', 'string', 'min:2', 'max:120', 'persian_alpha'],
            'national_code' => $nationalRules,
            'is_foreign' => ['nullable', 'boolean'],
            'passport_number' => $passportRules,
            'patient_code' => ['nullable', 'string', 'max:32', $patientCodeUnique],
            'phone' => ['required', 'string', 'ir_mobile:zero'],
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
            'gender' => ['required', 'string', Rule::in(self::GENDERS)],
            'landline' => ['nullable', 'string', 'max:20', 'ir_phone:true'],
            'province' => ['nullable', 'string', 'max:120', 'persian_alpha'],
            'city' => ['nullable', 'string', 'max:120', 'persian_alpha'],
            'address' => ['nullable', 'string', 'max:2000'],
            'general_notes' => ['nullable', 'string', 'max:2000'],
        ], [
            'first_name.required' => 'نام بیمار را بنویسید.',
            'first_name.persian_alpha' => 'نام بیمار باید فقط با حروف فارسی نوشته شود (مثلاً آرزو یا علی‌رضا).',
            'first_name.min' => 'نام بیمار حداقل ۲ حرف باشد.',
            'first_name.max' => 'نام بیمار حداکثر ۱۲۰ حرف است.',
            'last_name.required' => 'نام خانوادگی بیمار را بنویسید.',
            'last_name.persian_alpha' => 'نام خانوادگی بیمار باید فقط با حروف فارسی نوشته شود (مثلاً رئیسی یا مؤمنی).',
            'last_name.min' => 'نام خانوادگی بیمار حداقل ۲ حرف باشد.',
            'last_name.max' => 'نام خانوادگی بیمار حداکثر ۱۲۰ حرف است.',
            'phone.required' => 'شماره موبایل بیمار الزامی است.',
            'phone.ir_mobile' => 'شماره موبایل باید ۱۱ رقم و با ۰۹ شروع شود (مثلاً 09121234567 یا ۰۹۱۲۱۲۳۴۵۶۷).',
            'national_code.ir_national_id' => 'کد ملی واردشده معتبر نیست؛ کد ملی ۱۰ رقم است و رقم کنترلی آن باید درست باشد (مثلاً 0013542419).',
            'national_code.unique' => 'این کد ملی قبلاً برای بیمار دیگری ثبت شده است.',
            'national_code.max' => 'کد ملی حداکثر ۲۰ رقم است.',
            'passport_number.required' => 'برای بیمار اتباع خارجی، شماره پاسپورت الزامی است.',
            'passport_number.min' => 'شماره پاسپورت حداقل ۶ کاراکتر است.',
            'passport_number.max' => 'شماره پاسپورت حداکثر ۲۰ کاراکتر است.',
            'passport_number.regex' => 'شماره پاسپورت فقط می‌تواند شامل حروف انگلیسی، ارقام و خط تیره باشد (مثلاً A1234567).',
            'passport_number.unique' => 'این شماره پاسپورت قبلاً برای پرونده دیگری ثبت شده است.',
            'patient_code.unique' => 'این شماره پرونده قبلاً ثبت شده است.',
            'patient_code.max' => 'شماره پرونده حداکثر ۳۲ کاراکتر است.',
            'email.email' => 'ایمیل وارد شده معتبر نیست.',
            'landline.ir_phone' => 'تلفن ثابت باید ۱۱ رقم با کد استان باشد؛ نمونه: 01133032510 یا ۰۱۱۳۳۰۳۲۵۱۰.',
            'province.persian_alpha' => 'نام استان باید فقط با حروف فارسی نوشته شود.',
            'province.max' => 'نام استان حداکثر ۱۲۰ حرف است.',
            'city.persian_alpha' => 'نام شهر باید فقط با حروف فارسی نوشته شود.',
            'city.max' => 'نام شهر حداکثر ۱۲۰ حرف است.',
            'gender.required' => 'جنسیت بیمار را انتخاب کنید.',
            'gender.in' => 'جنسیت انتخاب‌شده معتبر نیست.',
        ]);

        // Store the birth date as Gregorian Y-m-d (the column is a DATE), accepting Jalali or Gregorian input.
        $birthDate = $this->parseBirthDate(isset($data['birth_date']) ? (string) $data['birth_date'] : null);
        $data['birth_date'] = $birthDate instanceof Carbon ? $birthDate->format('Y-m-d') : null;

        return $data;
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

    /**
     * Explicit allowlist of columns written to the patients table.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function fillableFields(array $data): array
    {
        return [
            'first_name' => $data['first_name'],
            'last_name' => $data['last_name'],
            'national_code' => $data['national_code'] ?? null,
            'is_foreign' => (bool) ($data['is_foreign'] ?? false),
            'passport_number' => $data['passport_number'] ?? null,
            'patient_code' => $data['patient_code'] ?? null,
            'phone' => $data['phone'],
            'email' => $data['email'] ?? null,
            'birth_date' => $data['birth_date'] ?? null,
            'gender' => $data['gender'],
            'landline' => $data['landline'] ?? null,
            'province' => $data['province'] ?? null,
            'city' => $data['city'] ?? null,
            'address' => $data['address'] ?? null,
            'general_notes' => $data['general_notes'] ?? null,
        ];
    }

    /**
     * @return array<int, string>
     */
    private function searchTerms(string $search): array
    {
        $normalized = PersianDigits::toLatin($search);
        $terms = preg_split('/\s+/u', trim($normalized), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return array_slice($terms, 0, 4);
    }

    /**
     * @return array<string, string>
     */
    private function genderLabels(): array
    {
        return [
            'female' => 'زن',
            'male' => 'مرد',
            'other' => 'سایر',
            'unknown' => 'نامشخص',
        ];
    }
}
