<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\InteractsWithAdminPanel;
use App\Http\Controllers\Controller;
use App\Models\DoctorProfile;
use App\Models\Role;
use App\Models\StaffUser;
use App\Support\PersianDigits;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Doctor profiles (doctor_profiles + staff_users) — full CRUD.
 *
 * Schema note: doctor_profiles has NO "title" column — only specialty,
 * degree, medical_council_code, bio and is_bookable. The doctor's name,
 * phone and email live on the linked staff_users row (unique staff_user_id).
 *
 * create()/store() support two modes in one form:
 *   - mode=new       : create a StaffUser (name/phone/email/password/is_active)
 *                      + attach the "doctor" role if it exists in `roles`
 *                      + create the DoctorProfile — all inside DB::transaction().
 *   - mode=existing  : attach a DoctorProfile to a staff_users row that does
 *                      not have a doctor_profile yet.
 *
 * destroy() is blocked when the doctor has appointments, working_hours or
 * schedule_exceptions, so booking history and schedules are never orphaned.
 * The linked staff_users account is left untouched.
 *
 * Eager-load closures are intentionally UNTYPED (`static fn ($q) => ...`) —
 * the Laravel 13 eager-load fix is preserved.
 */
class DoctorController extends Controller
{
    use InteractsWithAdminPanel;

    private const MODE_NEW = 'new';
    private const MODE_EXISTING = 'existing';

    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));

        $query = DoctorProfile::query()
            ->with(['staff_user' => static fn ($q) => $q->withTrashed()])
            ->withCount(['appointments', 'working_hours']);

        if ($search !== '') {
            $like = '%' . PersianDigits::toLatin($search) . '%';

            $query->where(function (EloquentBuilder $q) use ($like): void {
                $q->where('specialty', 'like', $like)
                    ->orWhere('degree', 'like', $like)
                    ->orWhere('medical_council_code', 'like', $like)
                    ->orWhereHas('staff_user', function (EloquentBuilder $sq) use ($like): void {
                        $sq->withTrashed()->where('name', 'like', $like)
                            ->orWhere('phone', 'like', $like);
                    });
            });
        }

        $doctors = $query
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        return view('admin.pages.doctors.index', array_merge([
            'doctors' => $doctors,
            'search' => $search,
        ], $this->adminLayoutData()));
    }

    /**
     * GET /admin/doctors/create
     * One form with two modes: brand-new staff account OR link an existing staff member.
     */
    public function create(): View
    {
        $availableStaff = StaffUser::query()
            ->whereDoesntHave('doctor_profile')
            ->orderBy('name')
            ->get(['id', 'name', 'phone', 'is_active']);

        return view('admin.pages.doctors.create', array_merge([
            'doctorProfile' => new DoctorProfile(['is_bookable' => true]),
            'availableStaff' => $availableStaff,
        ], $this->adminLayoutData()));
    }

    /**
     * POST /admin/doctors
     */
    public function store(Request $request): RedirectResponse
    {
        $mode = $this->normalizeMode($request->input('mode', self::MODE_NEW));
        $request->merge(['mode' => $mode]);

        $this->normalizeInput($request);

        $councilUnique = Rule::unique('doctor_profiles', 'medical_council_code');

        $rules = [
            'mode' => ['required', Rule::in([self::MODE_NEW, self::MODE_EXISTING])],
            'medical_council_code' => ['nullable', 'string', 'max:50', $councilUnique],
            'specialty' => ['nullable', 'string', 'max:190'],
            'degree' => ['nullable', 'string', 'max:190'],
            'bio' => ['nullable', 'string', 'max:2000'],
            'is_bookable' => ['nullable', 'boolean'],
        ];

        if ($mode === self::MODE_NEW) {
            $rules += [
                'name' => ['required', 'string', 'min:2', 'max:190'],
                'phone' => ['required', 'string', 'ir_mobile:zero', Rule::unique('staff_users', 'phone')],
                'email' => ['nullable', 'email', 'max:190', Rule::unique('staff_users', 'email')],
                'password' => ['required', 'string', 'min:8', 'max:255', 'confirmed'],
                'is_active' => ['nullable', 'boolean'],
            ];
        } else {
            $rules += [
                'staff_user_id' => [
                    'required',
                    'integer',
                    Rule::exists('staff_users', 'id')->whereNull('deleted_at'),
                    function (string $attribute, mixed $value, \Closure $fail): void {
                        if ($value !== null && $value !== '' && DoctorProfile::query()->where('staff_user_id', (int) $value)->exists()) {
                            $fail('این پرسنل از قبل پروفایل پزشک دارد؛ برای تغییر اطلاعات، همان پروفایل پزشک را ویرایش کنید.');
                        }
                    },
                ],
            ];
        }

        $validated = $request->validate($rules, $this->validationMessages());

        $isBookable = array_key_exists('is_bookable', $validated) ? (bool) $validated['is_bookable'] : true;

        if ($mode === self::MODE_NEW) {
            $password = (string) $request->input('password', '');
            $isActive = array_key_exists('is_active', $validated) ? (bool) $validated['is_active'] : true;

            /** @var array{0: StaffUser, 1: DoctorProfile} $result */
            $result = DB::transaction(function () use ($validated, $password, $isActive, $isBookable): array {
                $staffUser = new StaffUser();
                $staffUser->name = (string) $validated['name'];
                $staffUser->phone = (string) $validated['phone'];
                $staffUser->email = $validated['email'] ?? null;
                $staffUser->password = $password; // hashed by the model's "hashed" cast
                $staffUser->is_active = $isActive;
                $staffUser->save();

                // Attach the "doctor" role when the roles table has been seeded.
                $doctorRoleId = Role::query()->where('name', 'doctor')->value('id');

                if ($doctorRoleId !== null) {
                    $staffUser->roles()->syncWithoutDetaching([(int) $doctorRoleId]);
                }

                $doctorProfile = DoctorProfile::query()->create([
                    'staff_user_id' => (int) $staffUser->id,
                    'medical_council_code' => $validated['medical_council_code'] ?? null,
                    'specialty' => $validated['specialty'] ?? null,
                    'degree' => $validated['degree'] ?? null,
                    'bio' => $validated['bio'] ?? null,
                    'is_bookable' => $isBookable,
                ]);

                return [$staffUser, $doctorProfile];
            });

            [$staffUser, $doctorProfile] = $result;

            $this->writeAuditLog(
                $request,
                'doctor.created',
                $doctorProfile,
                null,
                [],
                [
                    'doctor_profile_id' => (int) $doctorProfile->id,
                    'staff_user_id' => (int) $staffUser->id,
                    'name' => $staffUser->name,
                    'phone' => $staffUser->phone,
                    'email' => $staffUser->email,
                    'specialty' => $doctorProfile->specialty,
                    'degree' => $doctorProfile->degree,
                    'medical_council_code' => $doctorProfile->medical_council_code,
                    'is_bookable' => (bool) $doctorProfile->is_bookable,
                    'is_active' => (bool) $staffUser->is_active,
                    'created_via' => 'new_staff_account',
                    'password' => '[REDACTED]',
                ],
            );

            return redirect()
                ->route('admin.doctors.index')
                ->with('success', 'پزشک «' . $staffUser->name . '» ساخته شد (حساب کاربری + پروفایل).');
        }

        $staffUser = StaffUser::query()->find((int) $validated['staff_user_id']);

        if ($staffUser === null) {
            return back()->withInput()->with('error', 'پرسنل انتخاب‌شده پیدا نشد؛ دوباره انتخاب کنید.');
        }

        $doctorProfile = DB::transaction(function () use ($staffUser, $validated, $isBookable): DoctorProfile {
            return DoctorProfile::query()->create([
                'staff_user_id' => (int) $staffUser->id,
                'medical_council_code' => $validated['medical_council_code'] ?? null,
                'specialty' => $validated['specialty'] ?? null,
                'degree' => $validated['degree'] ?? null,
                'bio' => $validated['bio'] ?? null,
                'is_bookable' => $isBookable,
            ]);
        });

        $this->writeAuditLog(
            $request,
            'doctor.created',
            $doctorProfile,
            null,
            [],
            [
                'doctor_profile_id' => (int) $doctorProfile->id,
                'staff_user_id' => (int) $staffUser->id,
                'name' => $staffUser->name,
                'phone' => $staffUser->phone,
                'specialty' => $doctorProfile->specialty,
                'degree' => $doctorProfile->degree,
                'medical_council_code' => $doctorProfile->medical_council_code,
                'is_bookable' => (bool) $doctorProfile->is_bookable,
                'created_via' => 'existing_staff_user',
            ],
        );

        return redirect()
            ->route('admin.doctors.index')
            ->with('success', 'پروفایل پزشک برای «' . $staffUser->name . '» ساخته شد و به حساب پرسنلی موجود متصل شد.');
    }

    /**
     * GET /admin/doctors/{doctorProfile}/edit
     */
    public function edit(DoctorProfile $doctorProfile): View
    {
        $staffUser = $doctorProfile->staff_user()->withTrashed()->first();

        if ($staffUser === null) {
            // FK guarantees the row exists; this only guards against unexpected data.
            $staffUser = new StaffUser();
        }

        $doctorProfile->setRelation('staff_user', $staffUser);

        return view('admin.pages.doctors.edit', array_merge([
            'doctorProfile' => $doctorProfile,
            'staffUser' => $staffUser,
        ], $this->adminLayoutData()));
    }

    /**
     * PATCH /admin/doctors/{doctorProfile}
     * Updates the doctor profile and (optionally) the linked StaffUser name/phone/email.
     */
    public function update(Request $request, DoctorProfile $doctorProfile): RedirectResponse
    {
        $staffUser = $doctorProfile->staff_user()->withTrashed()->first();

        if ($staffUser === null) {
            return redirect()
                ->route('admin.doctors.index')
                ->with('error', 'حساب پرسنلی متصل به این پزشک پیدا نشد؛ ابتدا حساب پرسنل را بررسی کنید.');
        }

        $request->merge(['mode' => self::MODE_NEW]);

        $this->normalizeInput($request);

        $councilUnique = Rule::unique('doctor_profiles', 'medical_council_code')->ignore($doctorProfile->id);
        $phoneUnique = Rule::unique('staff_users', 'phone')->ignore($staffUser->id);
        $emailUnique = Rule::unique('staff_users', 'email')->ignore($staffUser->id);

        $validated = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:190'],
            'phone' => ['required', 'string', 'ir_mobile:zero', $phoneUnique],
            'email' => ['nullable', 'email', 'max:190', $emailUnique],
            'medical_council_code' => ['nullable', 'string', 'max:50', $councilUnique],
            'specialty' => ['nullable', 'string', 'max:190'],
            'degree' => ['nullable', 'string', 'max:190'],
            'bio' => ['nullable', 'string', 'max:2000'],
            'is_bookable' => ['nullable', 'boolean'],
        ], $this->validationMessages());

        $old = [
            'name' => $staffUser->name,
            'phone' => $staffUser->phone,
            'email' => $staffUser->email,
            'medical_council_code' => $doctorProfile->medical_council_code,
            'specialty' => $doctorProfile->specialty,
            'degree' => $doctorProfile->degree,
            'bio' => $doctorProfile->bio,
            'is_bookable' => (bool) $doctorProfile->is_bookable,
        ];

        DB::transaction(function () use ($validated, $staffUser, $doctorProfile): void {
            $staffUser->name = (string) $validated['name'];
            $staffUser->phone = (string) $validated['phone'];
            $staffUser->email = $validated['email'] ?? null;
            $staffUser->save();

            $doctorProfile->medical_council_code = $validated['medical_council_code'] ?? null;
            $doctorProfile->specialty = $validated['specialty'] ?? null;
            $doctorProfile->degree = $validated['degree'] ?? null;
            $doctorProfile->bio = $validated['bio'] ?? null;

            if (array_key_exists('is_bookable', $validated)) {
                $doctorProfile->is_bookable = (bool) $validated['is_bookable'];
            }

            $doctorProfile->save();
        });

        $this->writeAuditLog(
            $request,
            'doctor.updated',
            $doctorProfile,
            null,
            $old,
            [
                'doctor_profile_id' => (int) $doctorProfile->id,
                'staff_user_id' => (int) $staffUser->id,
                'name' => $staffUser->name,
                'phone' => $staffUser->phone,
                'email' => $staffUser->email,
                'medical_council_code' => $doctorProfile->medical_council_code,
                'specialty' => $doctorProfile->specialty,
                'degree' => $doctorProfile->degree,
                'bio' => $doctorProfile->bio,
                'is_bookable' => (bool) $doctorProfile->is_bookable,
            ],
        );

        return redirect()
            ->route('admin.doctors.index')
            ->with('success', 'اطلاعات پزشک «' . $staffUser->name . '» به‌روزرسانی شد.');
    }

    /**
     * DELETE /admin/doctors/{doctorProfile}
     * Blocked while appointments / working_hours (or schedule exceptions) reference the doctor.
     */
    public function destroy(Request $request, DoctorProfile $doctorProfile): RedirectResponse
    {
        $doctorProfile->loadMissing(['staff_user' => static fn ($q) => $q->withTrashed()]);

        $name = $doctorProfile->staff_user->name ?? ('#' . $doctorProfile->id);

        $appointmentsCount = $doctorProfile->appointments()->count();
        $workingHoursCount = $doctorProfile->working_hours()->count();

        if ($appointmentsCount > 0 || $workingHoursCount > 0) {
            return back()->with('error',
                'پزشک «' . $name . '» قابل حذف نیست: '
                . $appointmentsCount . ' نوبت و ' . $workingHoursCount . ' ساعت کاری به این پزشک وابسته است. '
                . 'برای کنار گذاشتن او، به‌جای حذف، رزرو پزشک را غیرفعال کنید (دکمهٔ «بستن رزرو»).'
            );
        }

        $exceptionsCount = $doctorProfile->schedule_exceptions()->count();

        if ($exceptionsCount > 0) {
            return back()->with('error',
                'پزشک «' . $name . '» ' . $exceptionsCount . ' استثنای برنامه دارد؛ ابتدا استثناهای برنامهٔ این پزشک را در صفحهٔ «ساعات کاری و استثناها» حذف کنید، '
                . 'یا به‌جای حذف، رزرو پزشک را غیرفعال کنید.'
            );
        }

        $snapshot = [
            'doctor_profile_id' => (int) $doctorProfile->id,
            'staff_user_id' => (int) $doctorProfile->staff_user_id,
            'name' => $doctorProfile->staff_user->name ?? null,
            'phone' => $doctorProfile->staff_user->phone ?? null,
            'medical_council_code' => $doctorProfile->medical_council_code,
            'specialty' => $doctorProfile->specialty,
            'degree' => $doctorProfile->degree,
            'bio' => $doctorProfile->bio,
            'is_bookable' => (bool) $doctorProfile->is_bookable,
        ];

        $doctorProfile->delete();

        $this->writeAuditLog($request, 'doctor.deleted', $doctorProfile, null, $snapshot, []);

        return redirect()
            ->route('admin.doctors.index')
            ->with('success', 'پروفایل پزشک «' . $name . '» حذف شد. حساب کاربری پرسنلی متصل به آن دست‌نخورده ماند.');
    }

    /**
     * PATCH /admin/doctors/{doctorProfile}/toggle
     * Flips doctor_profiles.is_bookable (whether patients can book this doctor).
     */
    public function toggle(Request $request, DoctorProfile $doctorProfile): RedirectResponse
    {
        $old = (bool) $doctorProfile->is_bookable;
        $doctorProfile->is_bookable = ! $old;
        $doctorProfile->save();

        $this->writeAuditLog(
            $request,
            'doctor.bookable_toggled',
            $doctorProfile,
            null,
            ['is_bookable' => $old],
            ['doctor_profile_id' => (int) $doctorProfile->id, 'is_bookable' => (bool) $doctorProfile->is_bookable],
        );

        return back()->with('success', $doctorProfile->is_bookable
            ? 'پزشک قابل رزرو شد.'
            : 'رزرو این پزشک غیرفعال شد.');
    }

    // ---------------------------------------------------------------------
    // Helpers
    // ---------------------------------------------------------------------

    private function normalizeMode(mixed $value): string
    {
        $mode = trim(PersianDigits::toLatin((string) ($value ?? '')));

        return in_array($mode, [self::MODE_NEW, self::MODE_EXISTING], true) ? $mode : self::MODE_NEW;
    }

    /**
     * Normalise Persian text, phone, email and digits BEFORE validation so
     * sadegh19b/laravel-persian-validation v2.1 rules (ir_mobile:zero) receive
     * clean Latin input.
     */
    private function normalizeInput(Request $request): void
    {
        $email = trim((string) $request->input('email', ''));
        $councilCode = trim(PersianDigits::toLatin((string) $request->input('medical_council_code', '')));

        $request->merge([
            'name' => PersianDigits::normalizePersianText((string) $request->input('name', '')),
            'phone' => PersianDigits::normalizePhone((string) $request->input('phone', '')),
            'email' => $email === '' ? null : strtolower($email),
            'medical_council_code' => $councilCode === '' ? null : $councilCode,
            'specialty' => $this->nullablePersianText($request->input('specialty')),
            'degree' => $this->nullablePersianText($request->input('degree')),
            'bio' => $this->nullableTrimmed($request->input('bio')),
        ]);
    }

    private function nullablePersianText(mixed $value): ?string
    {
        $normalized = PersianDigits::normalizePersianText((string) ($value ?? ''));

        return $normalized === '' ? null : $normalized;
    }

    private function nullableTrimmed(mixed $value): ?string
    {
        $trimmed = trim((string) ($value ?? ''));

        return $trimmed === '' ? null : $trimmed;
    }

    /**
     * @return array<string, string>
     */
    private function validationMessages(): array
    {
        return [
            'mode.required' => 'حالت ثبت پزشک را انتخاب کنید.',
            'mode.in' => 'حالت انتخاب‌شده معتبر نیست.',

            'name.required' => 'نام پزشک را بنویسید.',
            'name.min' => 'نام پزشک حداقل ۲ حرف باشد.',
            'name.max' => 'نام پزشک حداکثر ۱۹۰ حرف است.',

            'phone.required' => 'شماره موبایل پزشک الزامی است.',
            'phone.ir_mobile' => 'شماره موبایل باید ۱۱ رقم و با ۰۹ شروع شود (مثلاً 09121234567 یا ۰۹۱۲۱۲۳۴۵۶۷).',
            'phone.unique' => 'این شماره موبایل قبلاً برای حساب پرسنلی دیگری ثبت شده است.',

            'email.email' => 'ایمیل وارد شده معتبر نیست.',
            'email.max' => 'ایمیل حداکثر ۱۹۰ کاراکتر است.',
            'email.unique' => 'این ایمیل قبلاً برای حساب پرسنلی دیگری ثبت شده است.',

            'password.required' => 'برای پزشک جدید رمز عبور تعیین کنید.',
            'password.min' => 'رمز عبور حداقل ۸ کاراکتر باشد.',
            'password.max' => 'رمز عبور حداکثر ۲۵۵ کاراکتر است.',
            'password.confirmed' => 'تکرار رمز عبور با رمز عبور یکسان نیست.',

            'staff_user_id.required' => 'پرسنل موجود را برای اتصال انتخاب کنید.',
            'staff_user_id.integer' => 'پرسنل انتخاب‌شده معتبر نیست.',
            'staff_user_id.exists' => 'پرسنل انتخاب‌شده پیدا نشد یا حذف شده است.',

            'medical_council_code.max' => 'کد نظام پزشکی حداکثر ۵۰ کاراکتر است.',
            'medical_council_code.unique' => 'این کد نظام پزشکی قبلاً برای پزشک دیگری ثبت شده است.',

            'specialty.max' => 'تخصص حداکثر ۱۹۰ کاراکتر است.',
            'degree.max' => 'مدرک حداکثر ۱۹۰ کاراکتر است.',
            'bio.max' => 'بیوگرافی حداکثر ۲۰۰۰ کاراکتر است.',

            'is_bookable.boolean' => 'وضعیت رزرو پزشک معتبر نیست.',
            'is_active.boolean' => 'وضعیت فعال بودن حساب معتبر نیست.',
        ];
    }
}
