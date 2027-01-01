<?php

namespace App\Services\Booking;

use App\Models\Appointment;
use App\Models\Device;
use App\Models\DoctorProfile;
use App\Models\Patient;
use App\Models\Service;

/**
 * One canonical row-lock order shared by EVERY booking / reschedule /
 * cancellation flow:
 *
 *   1. patients          (FOR UPDATE)
 *   2. services          (FOR UPDATE)
 *   3. devices           (FOR UPDATE, ascending id when more than one)
 *   4. doctor_profiles   (FOR UPDATE, ascending id when more than one)
 *   5. appointments      (FOR UPDATE)
 *
 * Locking resources (including the shared device / doctor row, not just the
 * service row) fixes two concurrency bugs at once:
 *   - the deadlock between reschedule() (which used to lock appointment ->
 *     patient -> service) and store()/hold() (patient -> service -> appointment);
 *   - the shared-device race where two different services bound to the same
 *     device_id / doctor_profile_id could both pass the capacity check.
 *
 * D-05/D-06/D-07: lockResources() now RETURNS the freshly locked models
 * (patient, service, devices, doctor_profiles) and throws a clean
 * BookingDomainException when a requested resource no longer exists or — with
 * $requireActive = true — is deleted/inactive. Callers MUST use the returned
 * models (not the pre-lock objects) to recompute duration_minutes / ends_at
 * and pricing.
 *
 * Callers may pass a single id or an array of candidate ids (e.g. reschedule
 * moving from the old device/doctor to a new one); ids are de-duplicated and
 * locked in ascending order so two reschedules can never lock device rows in
 * opposite order.
 */
class BookingLockHelper
{
    /**
     * Lock the resource rows (patients -> services -> devices -> doctor_profiles)
     * and return the fresh locked models.
     *
     * @param  int|array<int, int|null>|null  $deviceIds
     * @param  int|array<int, int|null>|null  $doctorProfileIds
     * @return array{
     *     patient: Patient|null,
     *     service: Service|null,
     *     devices: array<int, Device>,
     *     doctor_profiles: array<int, DoctorProfile>
     * }
     *
     * @throws BookingDomainException when a locked row is missing (or inactive when $requireActive)
     */
    public function lockResources(
        ?int $patientId,
        ?int $serviceId,
        int|array|null $deviceIds = null,
        int|array|null $doctorProfileIds = null,
        bool $requireActive = false,
    ): array {
        $locked = [
            'patient' => null,
            'service' => null,
            'devices' => [],
            'doctor_profiles' => [],
        ];

        if ($patientId !== null && $patientId > 0) {
            /** @var Patient|null $patient */
            $patient = Patient::withTrashed()->whereKey($patientId)->lockForUpdate()->first();

            if ($patient === null) {
                throw new BookingDomainException('پروندهٔ بیمار مورد نظر پیدا نشد؛ لطفاً صفحه را دوباره باز کنید.', 'patient_id');
            }

            if ($requireActive && method_exists($patient, 'trashed') && $patient->trashed()) {
                throw new BookingDomainException('پروندهٔ بیمار انتخاب‌شده غیرفعال یا حذف شده است.', 'patient_id');
            }

            $locked['patient'] = $patient;
        }

        if ($serviceId !== null && $serviceId > 0) {
            /** @var Service|null $service */
            $service = Service::withTrashed()->whereKey($serviceId)->lockForUpdate()->first();

            if ($service === null) {
                throw new BookingDomainException('خدمت انتخاب‌شده پیدا نشد.', 'service_id');
            }

            if ($requireActive && ($service->trashed() || ! $service->is_active)) {
                throw new BookingDomainException('خدمت انتخاب‌شده فعال نیست.', 'service_id');
            }

            $locked['service'] = $service;
        }

        foreach ($this->normalizeIds($deviceIds) as $deviceId) {
            /** @var Device|null $device */
            $device = Device::withTrashed()->whereKey($deviceId)->lockForUpdate()->first();

            if ($device === null) {
                throw new BookingDomainException('دستگاه انتخاب‌شده پیدا نشد.', 'device_id');
            }

            if ($requireActive && ($device->trashed() || ! $device->is_active)) {
                throw new BookingDomainException('دستگاه انتخاب‌شده فعال نیست؛ لطفاً زمان یا خدمت دیگری انتخاب کنید.', 'device_id');
            }

            $locked['devices'][$deviceId] = $device;
        }

        foreach ($this->normalizeIds($doctorProfileIds) as $doctorId) {
            /** @var DoctorProfile|null $doctorProfile */
            $doctorProfile = DoctorProfile::query()->whereKey($doctorId)->lockForUpdate()->first();

            if ($doctorProfile === null) {
                throw new BookingDomainException('پزشک انتخاب‌شده پیدا نشد.', 'doctor_profile_id');
            }

            if ($requireActive && ! $doctorProfile->is_bookable) {
                throw new BookingDomainException('پزشک انتخاب‌شده قابلیت رزرو ندارد.', 'doctor_profile_id');
            }

            $locked['doctor_profiles'][$doctorId] = $doctorProfile;
        }

        return $locked;
    }

    /**
     * Strict variant for NEW bookings: every locked resource must exist and be
     * active. Returns the fresh locked models.
     *
     * @param  int|array<int, int|null>|null  $deviceIds
     * @param  int|array<int, int|null>|null  $doctorProfileIds
     * @return array{
     *     patient: Patient|null,
     *     service: Service|null,
     *     devices: array<int, Device>,
     *     doctor_profiles: array<int, DoctorProfile>
     * }
     *
     * @throws BookingDomainException
     */
    public function lockBookingResources(
        ?int $patientId,
        int $serviceId,
        int|array|null $deviceIds = null,
        int|array|null $doctorProfileIds = null,
    ): array {
        return $this->lockResources($patientId, $serviceId, $deviceIds, $doctorProfileIds, true);
    }

    /**
     * Lock a single appointment row (last in the canonical order).
     */
    public function lockAppointment(int $appointmentId): ?Appointment
    {
        return Appointment::query()->whereKey($appointmentId)->lockForUpdate()->first();
    }

    /**
     * Lock the full chain (patient -> service -> device -> doctor -> appointment)
     * for an existing appointment and return the fresh locked row.
     */
    public function lockForAppointment(Appointment $appointment): ?Appointment
    {
        $this->lockResources(
            $appointment->patient_id !== null ? (int) $appointment->patient_id : null,
            $appointment->service_id !== null ? (int) $appointment->service_id : null,
            $appointment->device_id !== null ? (int) $appointment->device_id : null,
            $appointment->doctor_profile_id !== null ? (int) $appointment->doctor_profile_id : null,
        );

        return $this->lockAppointment((int) $appointment->id);
    }

    /**
     * @param  int|array<int, int|null>|null  $ids
     * @return array<int, int>
     */
    private function normalizeIds(int|array|null $ids): array
    {
        if ($ids === null) {
            return [];
        }

        $list = is_array($ids) ? $ids : [$ids];
        $clean = [];

        foreach ($list as $id) {
            if ($id !== null && (int) $id > 0) {
                $clean[(int) $id] = (int) $id;
            }
        }

        sort($clean, SORT_NUMERIC);

        return array_values($clean);
    }
}
