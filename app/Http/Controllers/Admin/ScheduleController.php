<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\InteractsWithAdminPanel;
use App\Http\Controllers\Controller;
use App\Models\ClinicBranch;
use App\Models\Device;
use App\Models\DoctorProfile;
use App\Models\ScheduleException;
use App\Models\Service;
use App\Models\WorkingHour;
use App\Support\JalaliDate;
use App\Support\PersianDigits;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Working hours (working_hours) and schedule exceptions (schedule_exceptions)
 * — full CRUD for the admin "ساعات کاری و استثناها" page.
 *
 * working_hours.weekday: 0 = Sunday ... 6 = Saturday (as documented in the migration).
 * working_hours: is_active=true rows feed the booking slot engine (SlotAvailability::rangesFor);
 *   inactive rows are kept but produce no slots.
 * schedule_exceptions.type: closed (whole day, starts_at/ends_at = NULL) /
 *   blocked (time range removed from slots) / extra_hours (time range added to slots).
 * schedule_exceptions.exception_date accepts BOTH Jalali (1405/10/11, ۱۴۰۵/۱۰/۱۱) and
 *   Gregorian (2027-01-01) input via App\Support\JalaliDate::parseInput().
 *
 * The index() eager-load closures are intentionally untyped (static fn ($q) => ...)
 * — the Laravel 13 eager-load fix from taban-admin-eager-load-fix is preserved.
 */
class ScheduleController extends Controller
{
    use InteractsWithAdminPanel;

    /** Weekday labels keyed by the DB value: 0 = Sunday ... 6 = Saturday. */
    private const WEEKDAY_LABELS = [
        0 => 'یکشنبه',
        1 => 'دوشنبه',
        2 => 'سه‌شنبه',
        3 => 'چهارشنبه',
        4 => 'پنج‌شنبه',
        5 => 'جمعه',
        6 => 'شنبه',
    ];

    /** Persian week order for the add-form dropdown: Saturday ... Friday. */
    private const WEEKDAY_ORDER = [6, 0, 1, 2, 3, 4, 5];

    /** schedule_exceptions.type enum values (matches the migration). */
    private const EXCEPTION_TYPES = ['closed', 'extra_hours', 'blocked'];

    private const EXCEPTION_TYPE_LABELS = [
        'closed' => 'تعطیل',
        'extra_hours' => 'ساعات اضافه',
        'blocked' => 'مسدود (بلاک)',
    ];

    public function index(Request $request): View
    {
        $branchId = $this->positiveIntOrNull($request->query('branch_id'));

        $relations = [
            'clinic_branch',
            'service' => static fn ($q) => $q->withTrashed(),
            'device' => static fn ($q) => $q->withTrashed(),
            'doctor_profile.staff_user',
        ];

        $workingHoursQuery = WorkingHour::query()->with($relations);
        $exceptionsQuery = ScheduleException::query()->with($relations);

        if ($branchId !== null) {
            $workingHoursQuery->where('clinic_branch_id', $branchId);
            $exceptionsQuery->where('clinic_branch_id', $branchId);
        }

        $workingHours = $workingHoursQuery
            ->orderBy('weekday')
            ->orderBy('starts_at')
            ->limit(200)
            ->get();

        $exceptions = $exceptionsQuery
            ->orderByDesc('exception_date')
            ->orderByDesc('id')
            ->limit(100)
            ->get();

        $branches = ClinicBranch::query()->orderBy('name')->get(['id', 'name']);

        $services = Service::query()
            ->orderBy('name')
            ->get(['id', 'name', 'is_active']);

        $devices = Device::query()
            ->orderBy('name')
            ->get(['id', 'name', 'clinic_branch_id', 'is_active']);

        $doctors = DoctorProfile::query()
            ->with('staff_user')
            ->orderBy('id')
            ->get(['id', 'staff_user_id', 'specialty']);

        // Group working hours by weekday (0..6) for a clean weekly table.
        $workingHoursByWeekday = [];

        foreach (self::WEEKDAY_LABELS as $weekday => $label) {
            $workingHoursByWeekday[$weekday] = $workingHours->filter(
                static fn (WorkingHour $hour): bool => (int) $hour->weekday === $weekday
            )->values();
        }

        return view('admin.pages.schedules.index', array_merge([
            'workingHoursByWeekday' => $workingHoursByWeekday,
            'workingHoursCount' => $workingHours->count(),
            'exceptions' => $exceptions,
            'weekdayLabels' => self::WEEKDAY_LABELS,
            'weekdayOrder' => self::WEEKDAY_ORDER,
            'exceptionTypeLabels' => self::EXCEPTION_TYPE_LABELS,
            'branches' => $branches,
            'services' => $services,
            'devices' => $devices,
            'doctors' => $doctors,
            'branchId' => $branchId,
            // Read-only reference card values (how these rows turn into booking slots).
            'bookingSlotStepMinutes' => max(10, (int) config('booking.slot_step_minutes', 30)),
            'bookingHorizonDays' => max(1, min(14, (int) config('booking.horizon_days', 7))),
            'bookingDefaultHoursFallback' => (bool) config('booking.use_default_hours_when_missing', true),
            'bookingDefaultStart' => (string) config('booking.default_hours.starts_at', '09:00'),
            'bookingDefaultEnd' => (string) config('booking.default_hours.ends_at', '18:00'),
        ], $this->adminLayoutData()));
    }

    // ---------------------------------------------------------------------
    // working_hours
    // ---------------------------------------------------------------------

    public function storeWorkingHour(Request $request): RedirectResponse
    {
        $weekdayRaw = $request->input('weekday');
        $weekdayValue = is_string($weekdayRaw) ? trim(PersianDigits::toLatin($weekdayRaw)) : $weekdayRaw;

        $data = [
            'clinic_branch_id' => $this->positiveIntOrNull($request->input('clinic_branch_id')),
            'service_id' => $this->positiveIntOrNull($request->input('service_id')),
            'device_id' => $this->positiveIntOrNull($request->input('device_id')),
            'doctor_profile_id' => $this->positiveIntOrNull($request->input('doctor_profile_id')),
            'weekday' => is_numeric($weekdayValue) ? (int) $weekdayValue : $weekdayValue,
            'starts_at' => $this->normalizeTimeInput($request->input('starts_at')),
            'ends_at' => $this->normalizeTimeInput($request->input('ends_at')),
        ];

        $validator = Validator::make($data, [
            'clinic_branch_id' => ['required', 'integer', 'exists:clinic_branches,id'],
            'service_id' => ['nullable', 'integer', 'exists:services,id'],
            'device_id' => ['nullable', 'integer', 'exists:devices,id'],
            'doctor_profile_id' => ['nullable', 'integer', 'exists:doctor_profiles,id'],
            'weekday' => ['required', 'integer', 'between:0,6'],
            'starts_at' => ['required', 'date_format:H:i'],
            'ends_at' => ['required', 'date_format:H:i', 'after:starts_at'],
        ], $this->validationMessages());

        if ($validator->fails()) {
            return back()->withErrors($validator)->withInput();
        }

        $validated = $validator->validated();

        $clinicBranchId = (int) $validated['clinic_branch_id'];
        $serviceId = isset($validated['service_id']) ? (int) $validated['service_id'] : null;
        $deviceId = isset($validated['device_id']) ? (int) $validated['device_id'] : null;
        $doctorProfileId = isset($validated['doctor_profile_id']) ? (int) $validated['doctor_profile_id'] : null;
        $weekday = (int) $validated['weekday'];
        $startsAt = (string) $validated['starts_at'];
        $endsAt = (string) $validated['ends_at'];

        // Reject exact duplicate OR overlapping ACTIVE rows in the same exact scope
        // (clinic_branch_id + service_id + device_id + doctor_profile_id + weekday).
        $conflict = $this->findOverlappingWorkingHour(
            $clinicBranchId,
            $serviceId,
            $deviceId,
            $doctorProfileId,
            $weekday,
            $startsAt,
            $endsAt
        );

        if ($conflict !== null) {
            throw ValidationException::withMessages([
                'starts_at' => [
                    'این بازه با بازهٔ فعال «' . $this->describeWorkingHour($conflict) . '» در همان شعبه/خدمت/دستگاه/پزشک هم‌پوشانی دارد. '
                    . 'لطفاً ساعت‌ها را تغییر دهید یا ابتدا بازهٔ قبلی را غیرفعال/حذف کنید.',
                ],
            ]);
        }

        $now = now();

        // DB::table keeps the TIME columns as plain "HH:MM:SS" strings. The Eloquent
        // "datetime" cast on WorkingHour would otherwise serialize a full "Y-m-d H:i:s".
        $id = (int) DB::table('working_hours')->insertGetId([
            'clinic_branch_id' => $clinicBranchId,
            'service_id' => $serviceId,
            'device_id' => $deviceId,
            'doctor_profile_id' => $doctorProfileId,
            'weekday' => $weekday,
            'starts_at' => $startsAt . ':00',
            'ends_at' => $endsAt . ':00',
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $workingHour = WorkingHour::query()->find($id);

        $this->writeAuditLog($request, 'working_hour.created', $workingHour, null, [], [
            'working_hour_id' => $id,
            'clinic_branch_id' => $clinicBranchId,
            'service_id' => $serviceId,
            'device_id' => $deviceId,
            'doctor_profile_id' => $doctorProfileId,
            'weekday' => $weekday,
            'starts_at' => $startsAt,
            'ends_at' => $endsAt,
            'is_active' => true,
        ]);

        return $this->redirectToSchedulesIndex($request)
            ->with('success', 'بازهٔ کاری جدید ثبت شد.');
    }

    public function toggleWorkingHour(Request $request, WorkingHour $workingHour): RedirectResponse
    {
        $oldState = (bool) $workingHour->is_active;
        $newState = ! $oldState;

        $workingHour->forceFill(['is_active' => $newState])->save();

        $this->writeAuditLog($request, 'working_hour.toggled', $workingHour, null, [
            'is_active' => $oldState,
        ], [
            'is_active' => $newState,
        ]);

        return $this->redirectToSchedulesIndex($request)
            ->with('success', $newState
                ? 'بازهٔ کاری فعال شد و دوباره در تولید اسلات‌های نوبت لحاظ می‌شود.'
                : 'بازهٔ کاری غیرفعال شد و دیگر اسلاتی از آن ساخته نمی‌شود.');
    }

    public function destroyWorkingHour(Request $request, WorkingHour $workingHour): RedirectResponse
    {
        $snapshot = [
            'clinic_branch_id' => $workingHour->clinic_branch_id,
            'service_id' => $workingHour->service_id,
            'device_id' => $workingHour->device_id,
            'doctor_profile_id' => $workingHour->doctor_profile_id,
            'weekday' => (int) $workingHour->weekday,
            'starts_at' => $this->formatTimeValue($workingHour->starts_at),
            'ends_at' => $this->formatTimeValue($workingHour->ends_at),
            'is_active' => (bool) $workingHour->is_active,
        ];

        $workingHour->delete();

        $this->writeAuditLog($request, 'working_hour.deleted', $workingHour, null, $snapshot, []);

        return $this->redirectToSchedulesIndex($request)
            ->with('success', 'بازهٔ کاری حذف شد.');
    }

    // ---------------------------------------------------------------------
    // schedule_exceptions
    // ---------------------------------------------------------------------

    public function storeException(Request $request): RedirectResponse
    {
        $typeRaw = $request->input('type');
        $type = is_string($typeRaw) ? trim(PersianDigits::toLatin($typeRaw)) : null;

        $reasonRaw = $request->input('reason');
        $reason = is_string($reasonRaw) ? trim($reasonRaw) : null;
        if ($reason === '') {
            $reason = null;
        }

        $exceptionDate = $this->resolveExceptionDate($request);

        $needsRange = in_array($type, ['blocked', 'extra_hours'], true);

        $data = [
            'clinic_branch_id' => $this->positiveIntOrNull($request->input('clinic_branch_id')),
            'service_id' => $this->positiveIntOrNull($request->input('service_id')),
            'device_id' => $this->positiveIntOrNull($request->input('device_id')),
            'doctor_profile_id' => $this->positiveIntOrNull($request->input('doctor_profile_id')),
            'exception_date' => $exceptionDate instanceof Carbon ? $exceptionDate->toDateString() : null,
            'type' => $type,
            'reason' => $reason,
            // closed = whole day: the time inputs are ignored and stored as NULL.
            'starts_at' => $needsRange ? $this->normalizeTimeInput($request->input('starts_at')) : null,
            'ends_at' => $needsRange ? $this->normalizeTimeInput($request->input('ends_at')) : null,
        ];

        $validator = Validator::make($data, [
            'clinic_branch_id' => ['nullable', 'integer', 'exists:clinic_branches,id'],
            'service_id' => ['nullable', 'integer', 'exists:services,id'],
            'device_id' => ['nullable', 'integer', 'exists:devices,id'],
            'doctor_profile_id' => ['nullable', 'integer', 'exists:doctor_profiles,id'],
            'exception_date' => ['required', 'date_format:Y-m-d'],
            'type' => ['required', Rule::in(self::EXCEPTION_TYPES)],
            'reason' => ['nullable', 'string', 'max:255'],
            'starts_at' => [Rule::requiredIf(static fn (): bool => $needsRange), 'nullable', 'date_format:H:i'],
            'ends_at' => [Rule::requiredIf(static fn (): bool => $needsRange), 'nullable', 'date_format:H:i', 'after:starts_at'],
        ], $this->validationMessages() + [
            'exception_date.required' => 'تاریخ استثنا الزامی است — تاریخ شمسی را انتخاب یا وارد کنید (مثلاً ۱۴۰۵/۱۰/۱۱).',
            'exception_date.date_format' => 'تاریخ استثنا معتبر نیست — تاریخ شمسی را دوباره وارد کنید (مثلاً ۱۴۰۵/۱۰/۱۱).',
        ]);

        if ($validator->fails()) {
            return back()->withErrors($validator)->withInput();
        }

        $validated = $validator->validated();

        $clinicBranchId = isset($validated['clinic_branch_id']) ? (int) $validated['clinic_branch_id'] : null;
        $serviceId = isset($validated['service_id']) ? (int) $validated['service_id'] : null;
        $deviceId = isset($validated['device_id']) ? (int) $validated['device_id'] : null;
        $doctorProfileId = isset($validated['doctor_profile_id']) ? (int) $validated['doctor_profile_id'] : null;
        $exceptionDateString = (string) $validated['exception_date'];
        $typeValue = (string) $validated['type'];
        $startsAt = $needsRange ? (string) $validated['starts_at'] : null;
        $endsAt = $needsRange ? (string) $validated['ends_at'] : null;

        $now = now();

        // DB::table keeps exception_date (DATE) and starts_at/ends_at (TIME) as plain
        // strings; the Eloquent "datetime" casts would send "Y-m-d H:i:s" values.
        $id = (int) DB::table('schedule_exceptions')->insertGetId([
            'clinic_branch_id' => $clinicBranchId,
            'service_id' => $serviceId,
            'device_id' => $deviceId,
            'doctor_profile_id' => $doctorProfileId,
            'exception_date' => $exceptionDateString,
            'starts_at' => $startsAt !== null ? $startsAt . ':00' : null,
            'ends_at' => $endsAt !== null ? $endsAt . ':00' : null,
            'type' => $typeValue,
            'reason' => $reason,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $exception = ScheduleException::query()->find($id);

        $this->writeAuditLog($request, 'schedule_exception.created', $exception, null, [], [
            'schedule_exception_id' => $id,
            'clinic_branch_id' => $clinicBranchId,
            'service_id' => $serviceId,
            'device_id' => $deviceId,
            'doctor_profile_id' => $doctorProfileId,
            'exception_date' => $exceptionDateString,
            'starts_at' => $startsAt,
            'ends_at' => $endsAt,
            'type' => $typeValue,
            'reason' => $reason,
        ]);

        return $this->redirectToSchedulesIndex($request)
            ->with('success', 'استثنای برنامه ثبت شد.');
    }

    public function destroyException(Request $request, ScheduleException $exception): RedirectResponse
    {
        $snapshot = [
            'clinic_branch_id' => $exception->clinic_branch_id,
            'service_id' => $exception->service_id,
            'device_id' => $exception->device_id,
            'doctor_profile_id' => $exception->doctor_profile_id,
            'exception_date' => $exception->exception_date instanceof \DateTimeInterface
                ? $exception->exception_date->format('Y-m-d')
                : (string) $exception->exception_date,
            'starts_at' => $exception->starts_at ? $this->formatTimeValue($exception->starts_at) : null,
            'ends_at' => $exception->ends_at ? $this->formatTimeValue($exception->ends_at) : null,
            'type' => (string) $exception->type,
            'reason' => $exception->reason,
        ];

        $exception->delete();

        $this->writeAuditLog($request, 'schedule_exception.deleted', $exception, null, $snapshot, []);

        return $this->redirectToSchedulesIndex($request)
            ->with('success', 'استثنای برنامه حذف شد.');
    }

    // ---------------------------------------------------------------------
    // Helpers
    // ---------------------------------------------------------------------

    /**
     * The visible Jalali field (typed/picked) wins when it parses; otherwise the
     * hidden Gregorian "exception_date" field from the picker is used.
     * Both Jalali (۱۴۰۵/۱۰/۱۱ / 1405-10-11) and Gregorian (2027-01-01) are accepted.
     */
    private function resolveExceptionDate(Request $request): ?Carbon
    {
        $jalaliRaw = $request->input('exception_date_jalali');
        $hiddenRaw = $request->input('exception_date');

        $jalaliInput = is_string($jalaliRaw) ? trim(PersianDigits::toLatin($jalaliRaw)) : '';
        $hiddenInput = is_string($hiddenRaw) ? trim(PersianDigits::toLatin($hiddenRaw)) : '';

        if ($jalaliInput !== '') {
            $parsed = JalaliDate::parseInput($jalaliInput);

            if ($parsed !== null) {
                return $parsed;
            }
        }

        if ($hiddenInput !== '') {
            return JalaliDate::parseInput($hiddenInput);
        }

        return null;
    }

    /**
     * First ACTIVE working_hours row in the same exact scope whose [starts_at, ends_at)
     * overlaps [startsAt, endsAt) on the same weekday.
     */
    private function findOverlappingWorkingHour(
        int $clinicBranchId,
        ?int $serviceId,
        ?int $deviceId,
        ?int $doctorProfileId,
        int $weekday,
        string $startsAt,
        string $endsAt
    ): ?WorkingHour {
        return WorkingHour::query()
            ->where('clinic_branch_id', $clinicBranchId)
            ->where('weekday', $weekday)
            ->where('is_active', true)
            ->when(
                $serviceId === null,
                static fn ($q) => $q->whereNull('service_id'),
                static fn ($q) => $q->where('service_id', $serviceId)
            )
            ->when(
                $deviceId === null,
                static fn ($q) => $q->whereNull('device_id'),
                static fn ($q) => $q->where('device_id', $deviceId)
            )
            ->when(
                $doctorProfileId === null,
                static fn ($q) => $q->whereNull('doctor_profile_id'),
                static fn ($q) => $q->where('doctor_profile_id', $doctorProfileId)
            )
            ->where('starts_at', '<', $endsAt . ':00')
            ->where('ends_at', '>', $startsAt . ':00')
            ->orderBy('starts_at')
            ->first();
    }

    private function describeWorkingHour(WorkingHour $hour): string
    {
        $weekday = (int) $hour->weekday;
        $label = self::WEEKDAY_LABELS[$weekday] ?? (string) $weekday;

        return $label . ' '
            . $this->formatTimeValue($hour->starts_at)
            . ' تا '
            . $this->formatTimeValue($hour->ends_at);
    }

    private function formatTimeValue(mixed $value): string
    {
        if ($value instanceof \DateTimeInterface) {
            return $value->format('H:i');
        }

        $string = trim((string) $value);

        return $string === '' ? '' : substr($string, 0, 5);
    }

    /**
     * Normalize a time input typed in Persian/Arabic digits or as "8:30" / "08:30:00"
     * into "HH:MM". Anything unrecognised is returned untouched so the
     * date_format:H:i rule reports it.
     */
    private function normalizeTimeInput(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        if (! is_string($value) && ! is_numeric($value)) {
            return null;
        }

        $value = trim(PersianDigits::toLatin((string) $value));

        if ($value === '') {
            return null;
        }

        if (preg_match('/^(\d{1,2}):(\d{1,2})(?::\d{1,2})?$/', $value, $matches) === 1) {
            $hour = (int) $matches[1];
            $minute = (int) $matches[2];

            if ($hour >= 0 && $hour <= 23 && $minute >= 0 && $minute <= 59) {
                return sprintf('%02d:%02d', $hour, $minute);
            }
        }

        return $value;
    }

    /**
     * @return array<string, string>
     */
    private function validationMessages(): array
    {
        return [
            'clinic_branch_id.required' => 'انتخاب شعبه الزامی است.',
            'clinic_branch_id.exists' => 'شعبهٔ انتخاب‌شده معتبر نیست.',
            'service_id.exists' => 'خدمت انتخاب‌شده معتبر نیست.',
            'device_id.exists' => 'دستگاه انتخاب‌شده معتبر نیست.',
            'doctor_profile_id.exists' => 'پزشک انتخاب‌شده معتبر نیست.',
            'weekday.required' => 'روز هفته را انتخاب کنید.',
            'weekday.integer' => 'روز هفته معتبر نیست.',
            'weekday.between' => 'روز هفته باید بین ۰ (یکشنبه) تا ۶ (شنبه) باشد.',
            'starts_at.required' => 'ساعت شروع الزامی است.',
            'starts_at.date_format' => 'ساعت شروع باید به قالب ۲۴ ساعته HH:MM باشد (مثلاً 09:00).',
            'ends_at.required' => 'ساعت پایان الزامی است.',
            'ends_at.date_format' => 'ساعت پایان باید به قالب ۲۴ ساعته HH:MM باشد (مثلاً 13:30).',
            'ends_at.after' => 'ساعت پایان باید بعد از ساعت شروع باشد.',
            'type.required' => 'نوع استثنا را انتخاب کنید.',
            'type.in' => 'نوع استثنا باید یکی از closed / blocked / extra_hours باشد.',
            'reason.string' => 'دلیل استثنا باید متن باشد.',
            'reason.max' => 'دلیل استثنا حداکثر ۲۵۵ کاراکتر است.',
        ];
    }

    /**
     * Redirect back to /admin/schedules keeping the branch filter (?branch_id=...).
     */
    private function redirectToSchedulesIndex(Request $request): RedirectResponse
    {
        $branchId = $this->positiveIntOrNull($request->input('return_branch_id'));

        if ($branchId === null) {
            $branchId = $this->positiveIntOrNull($request->query('branch_id'));
        }

        return redirect()->route('admin.schedules.index', $branchId !== null ? ['branch_id' => $branchId] : []);
    }

    private function positiveIntOrNull(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (is_string($value)) {
            $value = trim(PersianDigits::toLatin($value));
        }

        if (! is_numeric($value)) {
            return null;
        }

        $int = (int) $value;

        return $int > 0 ? $int : null;
    }
}
