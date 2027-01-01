<?php

namespace App\Services\Booking;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\ClinicBranch;
use App\Models\ClinicSetting;
use App\Models\Device;
use App\Models\ScheduleException;
use App\Models\Service;
use App\Models\WorkingHour;
use App\Support\JalaliDate;
use App\Support\Money;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;

/**
 * Shared slot engine used by BOTH the admin "New Appointment" form and the
 * patient online booking wizard, so both sides apply the exact same rules:
 *
 *  - working_hours (weekday 0=Sunday ... 6=Saturday) with branch/service scope
 *  - schedule_exceptions: closed (whole day) / blocked (time range) / extra_hours
 *  - service.duration_minutes, buffer_before_minutes, buffer_after_minutes
 *  - service.booking_lead_time_minutes
 *  - active appointments: awaiting_call, confirmed, checked_in, in_progress and
 *    pending holds whose hold_expires_at is still in the future (or null)
 *  - capacity_per_slot (device capacity when a device is bound, service capacity otherwise)
 *  - doctor_profile_id overlap (capacity 1)
 *  - service capacity inside the branch is ALWAYS enforced (device/doctor bound
 *    on either side can never bypass the service capacity check)
 *  - a single patient can never hold two active overlapping appointments —
 *    across all branches and services (hasPatientOverlap / patientBlockedRanges)
 */
class SlotAvailability
{
    public const ACTIVE_STATUSES = [
        AppointmentStatus::AWAITING_CALL->value,
        AppointmentStatus::CONFIRMED->value,
        AppointmentStatus::CHECKED_IN->value,
        AppointmentStatus::IN_PROGRESS->value,
    ];

    public function holdMinutes(): int
    {
        $fromDb = ClinicSetting::query()->where('key', 'booking_hold_minutes')->value('value');

        if ($fromDb !== null && is_numeric($fromDb) && (int) $fromDb > 0) {
            return (int) $fromDb;
        }

        $fallback = (int) config('booking.hold_minutes', 15);

        return $fallback > 0 ? $fallback : 15;
    }

    public function onlineDiscountPercent(?Service $service = null): float
    {
        if ($service !== null && $service->online_discount_percent !== null) {
            return max(0.0, min(100.0, (float) $service->online_discount_percent));
        }

        $fromDb = ClinicSetting::query()->where('key', 'online_booking_discount_percent')->value('value');

        $percent = ($fromDb !== null && is_numeric($fromDb))
            ? (float) $fromDb
            : (float) config('booking.online_discount_percent_default', 20);

        return max(0.0, min(100.0, $percent));
    }

    /**
     * Active appointments (pending holds only while not expired).
     */
    public function activeAppointmentsQuery(bool $lock = false): Builder
    {
        $query = Appointment::query();

        if ($lock) {
            $query->lockForUpdate();
        }

        return $query->where(function (Builder $q): void {
            $q->whereIn('status', self::ACTIVE_STATUSES)
                ->orWhere(function (Builder $pending): void {
                    $pending->where('status', AppointmentStatus::PENDING->value)
                        ->where(function (Builder $hold): void {
                            $hold->whereNull('hold_expires_at')->orWhere('hold_expires_at', '>', now());
                        });
                });
        });
    }

    /**
     * True when no active appointment blocks [$start, $end].
     *
     * Options (all optional except service_id):
     *   branch_id, service_id, device_id, device_capacity, service_capacity,
     *   buffer_before, buffer_after, doctor_profile_id, ignore_id,
     *   exclude_patient_id, lock
     *
     * @param  array<string, mixed>  $options
     */
    public function isSlotFree(Carbon $start, Carbon $end, array $options): bool
    {
        $lock = (bool) ($options['lock'] ?? false);
        $bufferBefore = max(0, (int) ($options['buffer_before'] ?? 0));
        $bufferAfter = max(0, (int) ($options['buffer_after'] ?? 0));

        $windowStart = $start->copy()->subMinutes($bufferBefore);
        $windowEnd = $end->copy()->addMinutes($bufferAfter);

        $base = $this->activeAppointmentsQuery($lock)
            ->where('starts_at', '<', $windowEnd)
            ->where('ends_at', '>', $windowStart);

        if (! empty($options['branch_id'])) {
            $base->where('clinic_branch_id', $options['branch_id']);
        }

        if (! empty($options['ignore_id'])) {
            $base->where('id', '!=', (int) $options['ignore_id']);
        }

        // Ignore only the patient's OWN unpaid website holds so they never block themselves
        // when they replace an unfinished booking (confirmed appointments still count).
        if (! empty($options['exclude_own_pending_patient_id'])) {
            $ownPatientId = (int) $options['exclude_own_pending_patient_id'];
            $base->where(function (Builder $q) use ($ownPatientId): void {
                $q->where('patient_id', '!=', $ownPatientId)
                    ->orWhere(function (Builder $inner): void {
                        $inner->where('status', '!=', AppointmentStatus::PENDING->value)
                            ->orWhere('booking_source', '!=', 'website');
                    });
            });
        }

        $serviceCapacity = max(1, (int) ($options['service_capacity'] ?? 1));
        $deviceCapacity = max(1, (int) ($options['device_capacity'] ?? $serviceCapacity));

        // 1) A doctor can only be in one room at a time.
        if (! empty($options['doctor_profile_id'])) {
            $doctorBusy = (clone $base)->where('doctor_profile_id', (int) $options['doctor_profile_id'])->exists();

            if ($doctorBusy) {
                return false;
            }
        }

        // 2) A device has its own per-slot capacity.
        if (! empty($options['device_id'])) {
            $deviceCount = (clone $base)->where('device_id', (int) $options['device_id'])->count();

            if ($deviceCount >= $deviceCapacity) {
                return false;
            }
        }

        // 3) Service capacity inside the branch. ALWAYS enforced when a service_id
        //    is given — even when a device or doctor is bound on either row — so a
        //    booking with device_id/doctor_profile_id can never bypass an existing
        //    service row in the same branch (and vice versa).
        if (! empty($options['service_id'])) {
            $serviceCount = (clone $base)->where('service_id', (int) $options['service_id'])->count();

            if ($serviceCount >= $serviceCapacity) {
                return false;
            }
        }

        return true;
    }

    /**
     * True when the patient ALREADY has an active appointment overlapping
     * [$start, $end] — across ALL branches and ALL services, because a patient
     * physically cannot be in two places / two procedures at the same instant.
     *
     * Options (all optional):
     *   ignore_id                     ignore this appointment id (when replacing it)
     *   exclude_own_pending_website   ignore ONLY status=pending AND booking_source=website
     *                                 rows of this patient (an unfinished web hold), so the
     *                                 patient can replace their own unpaid hold. confirmed,
     *                                 awaiting_call, checked_in, in_progress and manual
     *                                 pending rows STILL block the patient.
     *   lock                          add FOR UPDATE to the query
     *
     * @param  array<string, mixed>  $options
     */
    public function hasPatientOverlap(int $patientId, Carbon $start, Carbon $end, array $options = []): bool
    {
        $lock = (bool) ($options['lock'] ?? false);

        $query = $this->activeAppointmentsQuery($lock)
            ->where('patient_id', $patientId)
            ->where('starts_at', '<', $end)
            ->where('ends_at', '>', $start);

        if (! empty($options['ignore_id'])) {
            $query->where('id', '!=', (int) $options['ignore_id']);
        }

        if (! empty($options['exclude_own_pending_website'])) {
            $query->where(function (Builder $q): void {
                $q->where('status', '!=', AppointmentStatus::PENDING->value)
                    ->orWhere('booking_source', '!=', 'website');
            });
        }

        return $query->exists();
    }

    /**
     * Active appointments of the patient that block them in the booking wizard
     * (everything except their own unfinished website holds), inside [$from, $to].
     *
     * @return array<int, array{id: int, starts_at: Carbon, ends_at: Carbon, service_id: int|null, clinic_branch_id: int|null, status: string}>
     */
    public function patientBlockedRanges(int $patientId, Carbon $from, Carbon $to): array
    {
        $rows = $this->activeAppointmentsQuery(false)
            ->where('patient_id', $patientId)
            ->where('starts_at', '<', $to)
            ->where('ends_at', '>', $from)
            ->where(function (Builder $q): void {
                $q->where('status', '!=', AppointmentStatus::PENDING->value)
                    ->orWhere('booking_source', '!=', 'website');
            })
            ->orderBy('starts_at')
            ->get(['id', 'starts_at', 'ends_at', 'service_id', 'clinic_branch_id', 'status', 'booking_source']);

        $ranges = [];

        foreach ($rows as $row) {
            if ($row->starts_at === null || $row->ends_at === null) {
                continue;
            }

            $status = $row->status;

            $ranges[] = [
                'id' => (int) $row->id,
                'starts_at' => $row->starts_at instanceof Carbon ? $row->starts_at->copy() : Carbon::parse((string) $row->starts_at),
                'ends_at' => $row->ends_at instanceof Carbon ? $row->ends_at->copy() : Carbon::parse((string) $row->ends_at),
                'service_id' => $row->service_id !== null ? (int) $row->service_id : null,
                'clinic_branch_id' => $row->clinic_branch_id !== null ? (int) $row->clinic_branch_id : null,
                'status' => $status instanceof \BackedEnum ? (string) $status->value : (string) $status,
            ];
        }

        return $ranges;
    }

    /**
     * Default device for a service in a branch (service_device pivot, is_default first).
     */
    public function defaultDeviceFor(Service $service, ?ClinicBranch $branch): ?Device
    {
        $query = $service->devices()->where('devices.is_active', true);

        if ($branch !== null) {
            $branchId = $branch->id;
            $query->where(function (Builder $q) use ($branchId): void {
                $q->where('devices.clinic_branch_id', $branchId)->orWhereNull('devices.clinic_branch_id');
            });
        }

        return $query
            ->orderByDesc('service_device.is_default')
            ->orderBy('devices.id')
            ->first();
    }

    /**
     * Working-hour ranges and blocked ranges for a single day.
     *
     * When $doctorProfileId and/or $deviceId are supplied, working_hours rows
     * bound to a DIFFERENT doctor/device are ignored: only generic rows (NULL)
     * or rows matching the given resource are considered, and the most
     * specific matching rows win (service → device → doctor).
     *
     * @return array{ranges: array<int, array{0: Carbon, 1: Carbon}>, blocked: array<int, array{0: Carbon, 1: Carbon}>, closed: bool, fallback: bool}
     */
    public function rangesFor(Service $service, ?ClinicBranch $branch, Carbon $date, ?int $doctorProfileId = null, ?int $deviceId = null): array
    {
        $dayStart = $date->copy()->startOfDay();
        $weekday = (int) $dayStart->dayOfWeek; // 0 = Sunday ... 6 = Saturday (matches working_hours.weekday)
        $branchId = $branch?->id;

        $rows = WorkingHour::query()
            ->where('is_active', true)
            ->where('weekday', $weekday)
            ->where(function (Builder $q) use ($branchId): void {
                $q->whereNull('clinic_branch_id');

                if ($branchId !== null) {
                    $q->orWhere('clinic_branch_id', $branchId);
                }
            })
            ->where(function (Builder $q) use ($service): void {
                $q->whereNull('service_id')->orWhere('service_id', $service->id);
            })
            ->where(function (Builder $q) use ($doctorProfileId): void {
                $q->whereNull('doctor_profile_id');

                if ($doctorProfileId !== null) {
                    $q->orWhere('doctor_profile_id', $doctorProfileId);
                }
            })
            ->where(function (Builder $q) use ($deviceId): void {
                $q->whereNull('device_id');

                if ($deviceId !== null) {
                    $q->orWhere('device_id', $deviceId);
                }
            })
            ->orderBy('id')
            ->get();

        // Prefer the most specific matching rows: service, then device, then doctor.
        $chosen = $rows->whereNotNull('service_id');

        if ($chosen->isEmpty()) {
            $chosen = $rows->whereNull('service_id');
        }

        if ($deviceId !== null) {
            $deviceRows = $chosen->whereNotNull('device_id');

            if ($deviceRows->isNotEmpty()) {
                $chosen = $deviceRows;
            }
        }

        if ($doctorProfileId !== null) {
            $doctorRows = $chosen->whereNotNull('doctor_profile_id');

            if ($doctorRows->isNotEmpty()) {
                $chosen = $doctorRows;
            }
        }

        $ranges = [];
        $fallback = false;

        foreach ($chosen as $row) {
            $range = $this->makeRange($dayStart, $row->starts_at, $row->ends_at);

            if ($range !== null) {
                $ranges[] = $range;
            }
        }

        if ($ranges === []) {
            if ((bool) config('booking.use_default_hours_when_missing', true)) {
                $fallback = true;
                $range = $this->makeRange(
                    $dayStart,
                    (string) config('booking.default_hours.starts_at', '09:00'),
                    (string) config('booking.default_hours.ends_at', '18:00')
                );

                if ($range !== null) {
                    $ranges[] = $range;
                }
            }
        }

        $exceptions = ScheduleException::query()
            ->whereDate('exception_date', $dayStart->toDateString())
            ->where(function (Builder $q) use ($branchId): void {
                $q->whereNull('clinic_branch_id');

                if ($branchId !== null) {
                    $q->orWhere('clinic_branch_id', $branchId);
                }
            })
            ->where(function (Builder $q) use ($service): void {
                $q->whereNull('service_id')->orWhere('service_id', $service->id);
            })
            ->get();

        $blocked = [];
        $closed = false;

        foreach ($exceptions as $exception) {
            $type = (string) $exception->type;

            if ($type === 'closed') {
                $closed = true;
                continue;
            }

            if ($type === 'extra_hours' && $exception->starts_at && $exception->ends_at) {
                $range = $this->makeRange($dayStart, $exception->starts_at, $exception->ends_at);

                if ($range !== null) {
                    $ranges[] = $range;
                }
                continue;
            }

            if ($type === 'blocked') {
                $blocked[] = $this->makeRange($dayStart, $exception->starts_at ?? '00:00', $exception->ends_at ?? '23:59');
            }
        }

        $blocked = array_values(array_filter($blocked, static fn (?array $range): bool => $range !== null));

        if ($closed) {
            return ['ranges' => [], 'blocked' => [], 'closed' => true, 'fallback' => false];
        }

        return ['ranges' => $ranges, 'blocked' => $blocked, 'closed' => false, 'fallback' => $fallback];
    }

    /**
     * Whether the requested [$start, $end] falls inside working hours and is not blocked.
     */
    public function isWithinWorkingHours(Service $service, ?ClinicBranch $branch, Carbon $start, Carbon $end, ?int $doctorProfileId = null, ?int $deviceId = null): bool
    {
        $info = $this->rangesFor($service, $branch, $start->copy()->startOfDay(), $doctorProfileId, $deviceId);

        if ($info['ranges'] === []) {
            return false;
        }

        foreach ($info['ranges'] as [$rangeStart, $rangeEnd]) {
            if ($start->gte($rangeStart) && $end->lte($rangeEnd)) {
                foreach ($info['blocked'] as $blockedRange) {
                    if ($start->lt($blockedRange[1]) && $end->gt($blockedRange[0])) {
                        return false;
                    }
                }

                return true;
            }
        }

        return false;
    }

    /**
     * Upcoming days with their generated slots for the booking wizard.
     *
     * @return array<int, array{date: string, key: string, weekday_label: string, date_label: string, slots: array<int, array<string, mixed>>}>
     */
    public function daysWithSlots(Service $service, ?ClinicBranch $branch, ?int $doctorProfileId = null, ?int $deviceId = null, ?int $excludePatientId = null): array
    {
        $step = max(10, (int) config('booking.slot_step_minutes', 30));
        $horizon = max(1, min(14, (int) config('booking.horizon_days', 7)));
        $duration = max(5, (int) $service->duration_minutes);
        $leadMinutes = max(0, (int) $service->booking_lead_time_minutes);
        $earliest = now()->addMinutes($leadMinutes);
        $timezone = (string) config('app.timezone', 'UTC');

        $device = $deviceId !== null ? Device::query()->whereKey($deviceId)->where('is_active', true)->first() : null;
        $device = $device ?: $this->defaultDeviceFor($service, $branch);
        $deviceCapacity = (int) ($device->capacity_per_slot ?? $service->capacity_per_slot ?? 1);
        $bufferBefore = (int) $service->buffer_before_minutes;
        $bufferAfter = (int) $service->buffer_after_minutes;

        $days = [];

        // Pre-load this patient's blocking appointments for the whole horizon
        // (everything except their own unfinished website holds) so the wizard can
        // disable those slots with the caption «رزرو قبلی شما». This is the same
        // rule as hasPatientOverlap(), just fetched once instead of per slot.
        $patientBusyRanges = [];

        if ($excludePatientId !== null) {
            $patientBusyRanges = $this->patientBlockedRanges(
                $excludePatientId,
                now($timezone)->startOfDay(),
                now($timezone)->startOfDay()->addDays($horizon + 2)->endOfDay()
            );
        }

        for ($i = 0; $i < $horizon; $i++) {
            $day = now($timezone)->startOfDay()->addDays($i);
            $info = $this->rangesFor($service, $branch, $day, $doctorProfileId, $device?->id);

            if ($info['ranges'] === []) {
                continue;
            }

            $slots = [];
            $seen = [];

            foreach ($info['ranges'] as [$rangeStart, $rangeEnd]) {
                $cursor = $rangeStart->copy();

                while ($cursor->copy()->addMinutes($duration)->lte($rangeEnd)) {
                    $slotStart = $cursor->copy();
                    $slotEnd = $cursor->copy()->addMinutes($duration);
                    $cursor->addMinutes($step);

                    if ($slotStart->lt($earliest)) {
                        continue;
                    }

                    $key = $slotStart->format('Y-m-d H:i');

                    if (isset($seen[$key])) {
                        continue;
                    }
                    $seen[$key] = true;

                    $blocked = false;

                    foreach ($info['blocked'] as $blockedRange) {
                        if ($slotStart->lt($blockedRange[1]) && $slotEnd->gt($blockedRange[0])) {
                            $blocked = true;
                            break;
                        }
                    }

                    $free = ! $blocked && $this->isSlotFree($slotStart, $slotEnd, [
                        'branch_id' => $branch?->id,
                        'service_id' => $service->id,
                        'device_id' => $device?->id,
                        'device_capacity' => $deviceCapacity,
                        'service_capacity' => $service->capacity_per_slot,
                        'buffer_before' => $bufferBefore,
                        'buffer_after' => $bufferAfter,
                        'doctor_profile_id' => $doctorProfileId,
                        'exclude_own_pending_patient_id' => $excludePatientId,
                    ]);

                    $busyForPatient = false;

                    foreach ($patientBusyRanges as $busyRange) {
                        if ($slotStart->lt($busyRange['ends_at']) && $slotEnd->gt($busyRange['starts_at'])) {
                            $busyForPatient = true;
                            break;
                        }
                    }

                    $available = $free && ! $busyForPatient;
                    $caption = null;

                    if ($busyForPatient) {
                        $caption = 'رزرو قبلی شما';
                    } elseif (! $free) {
                        $caption = 'تکمیل';
                    }

                    $slots[] = [
                        'value' => $key,
                        'time' => Money::toPersianDigits($slotStart->format('H:i')),
                        'available' => $available,
                        'caption' => $caption,
                    ];
                }
            }

            if ($slots === []) {
                continue;
            }

            $days[] = [
                'date' => $day->format('Y-m-d'),
                'key' => 'day' . $i,
                'weekday_label' => JalaliDate::label($day, 'l'),
                'date_label' => JalaliDate::label($day, 'j F'),
                'slots' => $slots,
            ];

            if (count($days) >= 7) {
                break;
            }
        }

        return $days;
    }

    /**
     * @return array{0: Carbon, 1: Carbon}|null
     */
    private function makeRange(Carbon $dayStart, mixed $startsAt, mixed $endsAt): ?array
    {
        try {
            $startTime = Carbon::parse((string) $startsAt)->format('H:i');
            $endTime = Carbon::parse((string) $endsAt)->format('H:i');
        } catch (\Throwable) {
            return null;
        }

        $start = Carbon::parse($dayStart->format('Y-m-d') . ' ' . $startTime . ':00', $dayStart->timezone);
        $end = Carbon::parse($dayStart->format('Y-m-d') . ' ' . $endTime . ':00', $dayStart->timezone);

        if ($end->lte($start)) {
            return null;
        }

        return [$start, $end];
    }
}
