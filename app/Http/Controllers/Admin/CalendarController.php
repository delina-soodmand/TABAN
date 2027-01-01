<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\InteractsWithAdminPanel;
use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\ClinicBranch;
use App\Models\Device;
use App\Models\DoctorProfile;
use App\Models\Service;
use App\Support\JalaliDate;
use App\Support\PersianDigits;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Throwable;

/**
 * Reception timeline calendar for appointments (day + week views).
 *
 *   GET /admin/appointments/calendar?view=day|week&date=YYYY-MM-DD|1405/10/11
 *       &clinic_branch_id=..&group_by=device|doctor|service
 *
 * Day mode renders an hour/30-min slot grid (08:00–21:00, expanded automatically when
 * an appointment falls outside that window) with one column per Device / Doctor /
 * Service. Busy cells show colour-coded appointment chips linking to
 * admin.appointments.show; free cells link to admin.appointments.create with
 * branch + date + time + device/doctor/service pre-filled.
 *
 * Week mode renders a 7-day Saturday→Friday Jalali matrix with count badges and
 * quick appointment chips that open the day view or the appointment detail page.
 *
 * 100% offline: the Jalali picker (public/admin/js/jalali-picker.js + CSS) is local.
 * All eager-load closures below are type-hint free ($q) — never EloquentBuilder
 * inside with() (see the origin/main 15ecd50 eager-load fix).
 */
class CalendarController extends Controller
{
    use InteractsWithAdminPanel;

    private const SLOT_MINUTES = 30;
    private const DAY_START_HOUR = 8;
    private const DAY_END_HOUR = 21;

    /** Statuses that make a slot count as occupied. "pending" is handled separately. */
    private const OCCUPYING_STATUSES = [
        'awaiting_call', 'confirmed', 'checked_in', 'in_progress', 'completed',
    ];

    /** @var array<int, string> */
    private const VIEW_MODES = ['day', 'week'];

    /** @var array<int, string> */
    private const GROUP_BY = ['device', 'doctor', 'service'];

    /** @var array<int, string> */
    private const WEEKDAY_NAMES = ['شنبه', 'یک‌شنبه', 'دوشنبه', 'سه‌شنبه', 'چهارشنبه', 'پنج‌شنبه', 'جمعه'];

    public function index(Request $request): View
    {
        $layout = $this->adminLayoutData();

        $view = trim((string) $request->query('view', 'day'));

        if (! in_array($view, self::VIEW_MODES, true)) {
            $view = 'day';
        }

        $groupBy = trim((string) $request->query('group_by', 'device'));

        if (! in_array($groupBy, self::GROUP_BY, true)) {
            $groupBy = 'device';
        }

        $branches = ClinicBranch::query()
            ->orderByDesc('is_active')
            ->orderBy('id')
            ->get(['id', 'name', 'address', 'phone', 'is_active']);

        $activeBranches = $branches->where('is_active', true);

        $branchId = null;
        $branchQuery = null;

        if ($request->query->has('clinic_branch_id') || $request->query->has('branch_id')) {
            // An explicit filter wins: a numeric id selects that branch and an empty
            // value means "all branches" (همه شعبه‌ها).
            $branchQuery = $request->query->has('clinic_branch_id')
                ? $request->query('clinic_branch_id')
                : $request->query('branch_id');
            $branchId = $this->positiveIntOrNull($branchQuery);
        } else {
            $branchId = $activeBranches->first()->id ?? ($layout['activeBranch']->id ?? null);
        }

        $branch = $branchId !== null ? $branches->firstWhere('id', $branchId) : null;

        $date = $this->resolveDate($request);
        $today = Carbon::today((string) config('app.timezone', 'Asia/Tehran'));

        $statusLabels = $this->statusLabels();
        $statusClasses = $this->statusClasses();

        $staff = auth('staff')->user();
        $canCreate = $staff !== null
            && method_exists($staff, 'hasPermission')
            && $staff->hasPermission('appointments.create');

        $baseQuery = [
            'view' => $view,
            'group_by' => $groupBy,
            // Empty string = all branches; kept explicitly so prev/next/today links
            // preserve the "همه شعبه‌ها" choice instead of falling back to the default branch.
            'clinic_branch_id' => $branch?->id !== null ? (string) $branch->id : '',
        ];

        $dateJalali = JalaliDate::toJalaliString($date, 'Y/m/d');
        $todayUrl = route('admin.appointments.calendar', array_merge($baseQuery, [
            'date' => $today->toDateString(),
        ]));

        $shared = [
            'view' => $view,
            'groupBy' => $groupBy,
            'branches' => $branches,
            'branch' => $branch,
            'date' => $date,
            'dateJalali' => $dateJalali,
            'today' => $today,
            'todayUrl' => $todayUrl,
            'statusLabels' => $statusLabels,
            'statusClasses' => $statusClasses,
            'canCreate' => $canCreate,
        ];

        if ($view === 'week') {
            // Jalali week starts on Saturday. Carbon dayOfWeek: 0=Sunday ... 6=Saturday.
            $daysSinceSaturday = ((int) $date->dayOfWeek + 1) % 7;
            $weekStart = $date->copy()->startOfDay()->subDays($daysSinceSaturday);
            $weekEnd = $weekStart->copy()->addDays(7);

            $appointments = $this->dayAppointmentsQuery($weekStart, $weekEnd, $branch?->id)
                ->orderBy('starts_at')
                ->orderBy('id')
                ->get();

            $byDate = [];

            foreach ($appointments as $appointment) {
                if ($appointment->starts_at === null) {
                    continue;
                }

                $key = $appointment->starts_at->toDateString();

                if (! isset($byDate[$key])) {
                    $byDate[$key] = [];
                }

                $byDate[$key][] = $appointment;
            }

            $weekDays = [];

            for ($i = 0; $i < 7; $i++) {
                $day = $weekStart->copy()->addDays($i);
                $key = $day->toDateString();
                $dayAppointments = $byDate[$key] ?? [];

                $activeCount = 0;

                foreach ($dayAppointments as $appointment) {
                    if ($this->occupies($appointment)) {
                        $activeCount++;
                    }
                }

                $weekDays[] = [
                    'date' => $day,
                    'key' => $key,
                    'weekday_label' => self::WEEKDAY_NAMES[((int) $day->dayOfWeek + 1) % 7],
                    'date_label' => JalaliDate::label($day, 'j F Y'),
                    'date_short' => JalaliDate::toJalaliString($day, 'Y/m/d'),
                    'is_today' => $day->isSameDay($today),
                    'appointments' => $dayAppointments,
                    'count' => count($dayAppointments),
                    'active_count' => $activeCount,
                    'day_url' => route('admin.appointments.calendar', array_merge($baseQuery, [
                        'view' => 'day',
                        'date' => $key,
                    ])),
                    'create_url' => $canCreate
                        ? route('admin.appointments.create', array_filter([
                            'clinic_branch_id' => $branch?->id,
                            'booking_date' => $key,
                            'booking_date_jalali' => JalaliDate::toJalaliString($day, 'Y/m/d'),
                        ], static fn ($value): bool => $value !== null && $value !== ''))
                        : null,
                ];
            }

            $prevUrl = route('admin.appointments.calendar', array_merge($baseQuery, [
                'date' => $date->copy()->subWeek()->toDateString(),
            ]));
            $nextUrl = route('admin.appointments.calendar', array_merge($baseQuery, [
                'date' => $date->copy()->addWeek()->toDateString(),
            ]));

            return view('admin.pages.appointments.calendar', array_merge($shared, [
                'weekStart' => $weekStart,
                'weekEnd' => $weekEnd,
                'weekDays' => $weekDays,
                'weekTitle' => self::WEEKDAY_NAMES[0] . ' ' . JalaliDate::toJalaliString($weekStart, 'j F Y')
                    . ' تا ' . self::WEEKDAY_NAMES[6] . ' ' . JalaliDate::toJalaliString($weekStart->copy()->addDays(6), 'j F Y'),
                'prevUrl' => $prevUrl,
                'nextUrl' => $nextUrl,
                'prevLabel' => 'هفته قبل',
                'nextLabel' => 'هفته بعد',
            ], $layout));
        }

        // ---------------------------------------------------------------
        // Day mode
        // ---------------------------------------------------------------
        $dayStart = $date->copy()->startOfDay();
        $dayEnd = $dayStart->copy()->addDay();

        $appointments = $this->dayAppointmentsQuery($dayStart, $dayEnd, $branch?->id)
            ->orderBy('starts_at')
            ->orderBy('id')
            ->get();

        $columns = $this->buildColumns($groupBy, $branch?->id, $appointments);

        // Expand the visible window when appointments fall outside 08:00–21:00.
        $startHour = self::DAY_START_HOUR;
        $endHour = self::DAY_END_HOUR;

        foreach ($appointments as $appointment) {
            if ($appointment->starts_at === null || $appointment->ends_at === null) {
                continue;
            }

            $startHour = min($startHour, (int) $appointment->starts_at->format('G'));
            $endHour = max($endHour, (int) $appointment->ends_at->format('G') + ((int) $appointment->ends_at->format('i') > 0 ? 1 : 0));
        }

        $startHour = max(0, min(23, $startHour));
        $endHour = max($startHour + 1, min(24, $endHour));

        $slots = [];
        $cursor = $dayStart->copy()->setTime($startHour, 0, 0);
        $windowEnd = $endHour >= 24
            ? $dayEnd->copy()
            : $dayStart->copy()->setTime($endHour, 0, 0);

        while ($cursor->lt($windowEnd) && $cursor->lt($dayEnd)) {
            $slotStart = $cursor->copy();
            $slotEnd = $cursor->copy()->addMinutes(self::SLOT_MINUTES);

            if ($slotEnd->gt($dayEnd)) {
                break;
            }

            $slots[] = [
                'index' => count($slots),
                'start' => $slotStart,
                'end' => $slotEnd,
                'start_time' => $slotStart->format('H:i'),
                'end_time' => $slotEnd->format('H:i'),
                'label' => $slotStart->format('H:i'),
                'end_label' => $slotEnd->format('H:i'),
            ];

            $cursor->addMinutes(self::SLOT_MINUTES);
        }

        $cells = [];

        foreach ($columns as $column) {
            $cells[$column['key']] = [];

            foreach ($slots as $slot) {
                $cells[$column['key']][$slot['index']] = [
                    'busy' => false,
                    'appointments' => [],
                    'create_url' => $canCreate
                        ? $this->createUrl($slot['start'], $branch?->id, $column['params'])
                        : null,
                ];
            }
        }

        foreach ($appointments as $appointment) {
            if ($appointment->starts_at === null || $appointment->ends_at === null) {
                continue;
            }

            $columnKey = $this->columnKeyFor($appointment, $groupBy);

            if (! isset($cells[$columnKey])) {
                continue;
            }

            $occupies = $this->occupies($appointment);

            foreach ($slots as $slot) {
                if ($appointment->starts_at->lt($slot['end']) && $appointment->ends_at->gt($slot['start'])) {
                    $cells[$columnKey][$slot['index']]['appointments'][] = $appointment;

                    if ($occupies) {
                        $cells[$columnKey][$slot['index']]['busy'] = true;
                    }
                }
            }
        }

        $prevUrl = route('admin.appointments.calendar', array_merge($baseQuery, [
            'date' => $date->copy()->subDay()->toDateString(),
        ]));
        $nextUrl = route('admin.appointments.calendar', array_merge($baseQuery, [
            'date' => $date->copy()->addDay()->toDateString(),
        ]));

        return view('admin.pages.appointments.calendar', array_merge($shared, [
            'columns' => $columns,
            'slots' => $slots,
            'cells' => $cells,
            'dayTitle' => self::WEEKDAY_NAMES[((int) $date->dayOfWeek + 1) % 7] . ' ' . JalaliDate::label($date, 'j F Y'),
            'prevUrl' => $prevUrl,
            'nextUrl' => $nextUrl,
            'prevLabel' => 'روز قبل',
            'nextLabel' => 'روز بعد',
            'dayAppointmentsCount' => $appointments->count(),
        ], $layout));
    }

    // =====================================================================
    //  Query helpers
    // =====================================================================

    private function dayAppointmentsQuery(Carbon $from, Carbon $to, ?int $branchId): EloquentBuilder
    {
        $query = Appointment::query()->with([
            'patient' => static fn ($q) => $q->withTrashed(),
            'service' => static fn ($q) => $q->withTrashed(),
            'device' => static fn ($q) => $q->withTrashed(),
            'doctor_profile.staff_user',
        ])
            ->where('starts_at', '<', $to)
            ->where('ends_at', '>', $from);

        if ($branchId !== null) {
            $query->where('clinic_branch_id', $branchId);
        }

        return $query;
    }

    private function resolveDate(Request $request): Carbon
    {
        $timezone = (string) config('app.timezone', 'Asia/Tehran');

        $rawDate = trim(PersianDigits::toLatin((string) $request->query('date', '')));
        $rawJalali = trim(PersianDigits::toLatin((string) $request->query('date_jalali', '')));

        foreach ([$rawDate, $rawJalali] as $candidate) {
            if ($candidate === '') {
                continue;
            }

            $parsed = JalaliDate::parseInput($candidate);

            if ($parsed !== null) {
                return $parsed->copy()->timezone($timezone)->startOfDay();
            }
        }

        if ($rawDate !== '') {
            try {
                return Carbon::parse($rawDate, $timezone)->startOfDay();
            } catch (Throwable) {
                // fall through to today
            }
        }

        return Carbon::today($timezone);
    }

    /**
     * Whether this appointment occupies its slot.
     */
    private function occupies(Appointment $appointment): bool
    {
        $status = $appointment->status instanceof \BackedEnum
            ? (string) $appointment->status->value
            : (string) $appointment->status;

        if (in_array($status, ['cancelled', 'no_show'], true)) {
            return false;
        }

        if ($status === 'pending') {
            return $appointment->hold_expires_at === null || $appointment->hold_expires_at->isFuture();
        }

        return in_array($status, self::OCCUPYING_STATUSES, true);
    }

    // =====================================================================
    //  Columns (Device / Doctor / Service)
    // =====================================================================

    /**
     * @param  \Illuminate\Support\Collection<int, Appointment>  $appointments
     * @return array<int, array{key: string, title: string, meta: string, params: array<string, mixed>}>
     */
    private function buildColumns(string $groupBy, ?int $branchId, $appointments): array
    {
        $columns = [];

        if ($groupBy === 'doctor') {
            $doctors = DoctorProfile::query()
                ->with('staff_user:id,name')
                ->orderBy('id')
                ->get(['id', 'staff_user_id', 'specialty']);

            foreach ($doctors as $doctor) {
                $columns['doctor:' . $doctor->id] = [
                    'key' => 'doctor:' . $doctor->id,
                    'title' => (string) ($doctor->staff_user?->name ?? ('پزشک #' . $doctor->id)),
                    'meta' => (string) ($doctor->specialty ?? ''),
                    'params' => ['doctor_profile_id' => (int) $doctor->id],
                ];
            }
        } elseif ($groupBy === 'service') {
            $services = Service::query()
                ->where('is_active', true)
                ->orderBy('name')
                ->get(['id', 'name', 'duration_minutes']);

            foreach ($services as $service) {
                $columns['service:' . $service->id] = [
                    'key' => 'service:' . $service->id,
                    'title' => (string) $service->name,
                    'meta' => 'مدت: ' . (int) $service->duration_minutes . ' دقیقه',
                    'params' => ['service_id' => (int) $service->id],
                ];
            }
        } else {
            $deviceQuery = Device::query()->where('is_active', true);

            if ($branchId !== null) {
                $deviceQuery->where(function (EloquentBuilder $q) use ($branchId): void {
                    $q->where('clinic_branch_id', $branchId)->orWhereNull('clinic_branch_id');
                });
            }

            $devices = $deviceQuery->orderBy('name')->get(['id', 'clinic_branch_id', 'name', 'type']);

            foreach ($devices as $device) {
                $columns['device:' . $device->id] = [
                    'key' => 'device:' . $device->id,
                    'title' => (string) $device->name,
                    'meta' => $this->deviceTypeLabel((string) $device->type),
                    'params' => ['device_id' => (int) $device->id],
                ];
            }
        }

        // Add columns for appointments whose resource is not in the active list
        // (inactive/deleted device, unassigned doctor, missing service, ...).
        foreach ($appointments as $appointment) {
            $key = $this->columnKeyFor($appointment, $groupBy);

            if (isset($columns[$key])) {
                continue;
            }

            if ($groupBy === 'doctor') {
                $doctor = $appointment->doctor_profile;

                if ($appointment->doctor_profile_id === null) {
                    $columns[$key] = [
                        'key' => $key,
                        'title' => 'بدون پزشک',
                        'meta' => 'نوبت‌های بدون پزشک مشخص',
                        'params' => [],
                    ];
                } else {
                    $columns[$key] = [
                        'key' => $key,
                        'title' => (string) ($doctor?->staff_user?->name ?? ('پزشک #' . $appointment->doctor_profile_id)),
                        'meta' => (string) ($doctor?->specialty ?? ''),
                        'params' => ['doctor_profile_id' => (int) $appointment->doctor_profile_id],
                    ];
                }
            } elseif ($groupBy === 'service') {
                $columns[$key] = [
                    'key' => $key,
                    'title' => (string) ($appointment->service?->name ?? ('خدمت #' . $appointment->service_id)),
                    'meta' => $appointment->service ? 'مدت: ' . (int) $appointment->service->duration_minutes . ' دقیقه' : '',
                    'params' => ['service_id' => (int) $appointment->service_id],
                ];
            } else {
                if ($appointment->device_id === null) {
                    $columns[$key] = [
                        'key' => $key,
                        'title' => 'بدون دستگاه',
                        'meta' => 'نوبت‌های بدون دستگاه مشخص',
                        'params' => [],
                    ];
                } else {
                    $columns[$key] = [
                        'key' => $key,
                        'title' => (string) ($appointment->device?->name ?? ('دستگاه #' . $appointment->device_id)),
                        'meta' => $appointment->device ? $this->deviceTypeLabel((string) $appointment->device->type) : '',
                        'params' => ['device_id' => (int) $appointment->device_id],
                    ];
                }
            }
        }

        // Always keep the unassigned column when the grid would otherwise be empty.
        if ($columns === []) {
            $emptyKey = $groupBy === 'doctor' ? 'doctor:none' : ($groupBy === 'service' ? 'service:none' : 'device:none');

            $columns[$emptyKey] = [
                'key' => $emptyKey,
                'title' => $groupBy === 'doctor' ? 'بدون پزشک' : ($groupBy === 'service' ? 'بدون خدمت' : 'بدون دستگاه'),
                'meta' => 'موردی برای نمایش تعریف نشده است',
                'params' => [],
            ];
        }

        return array_values($columns);
    }

    private function columnKeyFor(Appointment $appointment, string $groupBy): string
    {
        if ($groupBy === 'doctor') {
            return 'doctor:' . ($appointment->doctor_profile_id ?? 'none');
        }

        if ($groupBy === 'service') {
            return 'service:' . ($appointment->service_id ?? 'none');
        }

        return 'device:' . ($appointment->device_id ?? 'none');
    }

    /**
     * @param  array<string, mixed>  $params
     */
    private function createUrl(Carbon $slotStart, ?int $branchId, array $params): string
    {
        $query = array_filter(array_merge([
            'clinic_branch_id' => $branchId,
            'booking_date' => $slotStart->toDateString(),
            'booking_date_jalali' => JalaliDate::toJalaliString($slotStart, 'Y/m/d'),
            'start_time' => $slotStart->format('H:i'),
        ], $params), static fn ($value): bool => $value !== null && $value !== '');

        return route('admin.appointments.create', $query);
    }

    // =====================================================================
    //  Labels
    // =====================================================================

    /**
     * @return array<string, string>
     */
    private function statusLabels(): array
    {
        return [
            'pending' => 'در انتظار ثبت',
            'awaiting_call' => 'در انتظار تماس پذیرش',
            'confirmed' => 'تأیید شده',
            'checked_in' => 'پذیرش شده',
            'in_progress' => 'در حال تصویربرداری',
            'completed' => 'تکمیل شده',
            'cancelled' => 'لغو شده',
            'no_show' => 'عدم مراجعه',
        ];
    }

    /**
     * @return array<string, string>
     */
    private function statusClasses(): array
    {
        return [
            'pending' => 'status-warn',
            'awaiting_call' => 'status-accent',
            'confirmed' => 'status-ok',
            'checked_in' => 'status-info',
            'in_progress' => 'status-info',
            'completed' => 'status-ok',
            'cancelled' => 'status-danger',
            'no_show' => 'status-neutral',
        ];
    }

    private function deviceTypeLabel(string $type): string
    {
        $labels = [
            'mri' => 'ام‌آر‌آی (MRI)',
            'ct' => 'سی‌تی‌اسکن (CT)',
            'ultrasound' => 'سونوگرافی',
            'xray' => 'رادیولوژی (X-Ray)',
            'mammography' => 'ماموگرافی',
            'other' => 'سایر',
        ];

        return $labels[$type] ?? $type;
    }

    private function positiveIntOrNull(mixed $value): ?int
    {
        if (is_string($value)) {
            $value = PersianDigits::toLatin(trim($value));
        }

        if (! is_numeric($value)) {
            return null;
        }

        $int = (int) $value;

        return $int > 0 ? $int : null;
    }
}
