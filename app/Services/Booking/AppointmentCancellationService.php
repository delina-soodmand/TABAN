<?php

namespace App\Services\Booking;

use App\Enums\AppointmentStatus;
use App\Enums\PaymentStatus;
use App\Models\Appointment;
use App\Models\AppointmentStatusHistory;
use App\Models\AuditLog;
use App\Models\DiscountRedemption;
use App\Models\Payment;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Single transactional source of truth for cancelling an appointment.
 *
 * Every cancellation path (admin cancel, admin status -> cancelled, patient
 * cancel, expired hold release, failed payment, replaced own hold) goes through
 * this service so the following always happen atomically:
 *
 *   - locks in the canonical order (patient -> service -> device -> doctor ->
 *     appointment) via BookingLockHelper;
 *   - guards terminal states using AppointmentStateMachine (completed /
 *     cancelled / no_show can never be cancelled again);
 *   - updates status = cancelled, cancelled_at, cancelled_by_staff_user_id,
 *     cancellation_reason, and clears hold_expires_at;
 *   - cancels ALL pending payments of the appointment (status -> cancelled);
 *   - frees the online discount quota (discount_redemptions rows removed);
 *   - optionally deletes the temporary referral upload on the private disk;
 *   - writes the AppointmentStatusHistory row and the AuditLog row
 *     (default action: appointment.cancelled).
 */
class AppointmentCancellationService
{
    public function __construct(private readonly BookingLockHelper $locks)
    {
    }

    /**
     * Cancel an appointment inside one transaction.
     *
     * Options (all optional):
     *   reason                      string|null  -> appointments.cancellation_reason (max 255)
     *   note                        string|null  -> appointment_status_histories.note
     *   staff_user_id               int|null     -> cancelled_by_staff_user_id (null for patient/system)
     *   patient_id                  int|null     -> audit_logs.patient_id (defaults to the appointment patient)
     *   audit_action                string       -> default 'appointment.cancelled'
     *   audit_old_values            array        -> default ['status' => <previous status>]
     *   audit_new_values            array        -> merged into the default new_values
     *   ip_address / user_agent     string|null  -> audit_logs context
     *   delete_referral_file        bool         -> delete referrals/... from the private disk (default false)
     *   delete_discount_redemptions bool         -> free discount quota (default true)
     *   allowed_from                array|null   -> optional whitelist of previous status values
     *
     * @param  array<string, mixed>  $options
     * @return array{status: string, cancelled: bool, already_cancelled: bool, blocked: bool, not_found: bool, message: ?string, previous_status: ?string, cancelled_payments: int, discount_redemptions_deleted: int}
     */
    public function cancel(Appointment $appointment, array $options = []): array
    {
        return DB::transaction(function () use ($appointment, $options): array {
            $locked = $this->locks->lockForAppointment($appointment);

            if ($locked === null) {
                return $this->outcome('not_found', false, [
                    'message' => 'نوبت مورد نظر پیدا نشد.',
                ]);
            }

            $previousStatus = $this->statusValue($locked->status);

            if ($previousStatus === AppointmentStatus::CANCELLED->value) {
                return $this->outcome('already_cancelled', false, [
                    'already_cancelled' => true,
                    'previous_status' => $previousStatus,
                    'message' => 'این نوبت از قبل لغو شده است.',
                ]);
            }

            $allowedFrom = $options['allowed_from'] ?? null;

            if (is_array($allowedFrom) && ! in_array($previousStatus, array_map('strval', $allowedFrom), true)) {
                return $this->outcome('blocked', false, [
                    'blocked' => true,
                    'previous_status' => $previousStatus,
                    'message' => 'این نوبت در وضعیت فعلی («' . AppointmentStateMachine::label($previousStatus) . '») قابل لغو نیست.',
                ]);
            }

            if (! AppointmentStateMachine::canTransition($previousStatus, AppointmentStatus::CANCELLED)) {
                return $this->outcome('blocked', false, [
                    'blocked' => true,
                    'previous_status' => $previousStatus,
                    'message' => 'نوبت «' . AppointmentStateMachine::label($previousStatus) . '» را نمی‌توان لغو کرد.',
                ]);
            }

            $hasReasonOption = array_key_exists('reason', $options);
            $reason = $hasReasonOption ? trim((string) ($options['reason'] ?? '')) : '';
            $finalReason = $reason !== ''
                ? mb_substr($reason, 0, 255)
                : ($locked->cancellation_reason !== null && $locked->cancellation_reason !== ''
                    ? mb_substr((string) $locked->cancellation_reason, 0, 255)
                    : null);

            $staffUserId = isset($options['staff_user_id']) && $options['staff_user_id'] !== null
                ? (int) $options['staff_user_id']
                : null;

            $referralPath = null;

            if (! empty($options['delete_referral_file'])) {
                $referralPath = $locked->referral_file_path;
                $locked->referral_file_path = null;
            }

            $locked->status = AppointmentStatus::CANCELLED;
            $locked->cancelled_at = now();
            $locked->cancelled_by_staff_user_id = $staffUserId;
            $locked->cancellation_reason = $finalReason;
            $locked->hold_expires_at = null;
            $locked->save();

            if ($referralPath !== null && $referralPath !== '') {
                // J-02: defer the physical file deletion until the DB transaction
                // has COMMITTED. Rolling back the transaction (or an outer
                // transaction) discards this callback, so a live prescription
                // file is never deleted for a cancellation that did not persist.
                $fileToDelete = $referralPath;

                DB::afterCommit(function () use ($fileToDelete): void {
                    try {
                        Storage::disk('private')->delete($fileToDelete);
                    } catch (Throwable) {
                        // File cleanup must never break the cancellation itself.
                    }
                });
            }

            // Any unpaid payment for this appointment can no longer be completed.
            $cancelledPayments = Payment::query()
                ->where('appointment_id', $locked->id)
                ->where('status', PaymentStatus::PENDING->value)
                ->update(['status' => PaymentStatus::CANCELLED->value]);

            $deleteDiscounts = array_key_exists('delete_discount_redemptions', $options)
                ? (bool) $options['delete_discount_redemptions']
                : true;

            $deletedRedemptions = 0;

            if ($deleteDiscounts) {
                $deletedRedemptions = DiscountRedemption::query()
                    ->where('appointment_id', $locked->id)
                    ->delete();
            }

            $note = array_key_exists('note', $options) ? trim((string) ($options['note'] ?? '')) : '';
            $historyNote = $note !== ''
                ? mb_substr($note, 0, 500)
                : ($finalReason ?? 'لغو نوبت');

            AppointmentStatusHistory::query()->create([
                'appointment_id' => $locked->id,
                'old_status' => $previousStatus,
                'new_status' => AppointmentStatus::CANCELLED->value,
                'changed_by_staff_user_id' => $staffUserId,
                'note' => $historyNote,
            ]);

            $auditAction = trim((string) ($options['audit_action'] ?? 'appointment.cancelled'));
            $auditAction = $auditAction !== '' ? $auditAction : 'appointment.cancelled';

            $oldValues = isset($options['audit_old_values']) && is_array($options['audit_old_values'])
                ? $options['audit_old_values']
                : ['status' => $previousStatus];

            $extraNewValues = isset($options['audit_new_values']) && is_array($options['audit_new_values'])
                ? $options['audit_new_values']
                : [];

            $newValues = array_merge([
                'status' => AppointmentStatus::CANCELLED->value,
                'cancellation_reason' => $finalReason,
                'booking_code' => $locked->booking_code,
                'cancelled_payments' => (int) $cancelledPayments,
                'discount_redemptions_deleted' => (int) $deletedRedemptions,
            ], $extraNewValues);

            $ipAddress = array_key_exists('ip_address', $options)
                ? $options['ip_address']
                : (app()->bound('request') ? request()->ip() : null);

            $userAgent = array_key_exists('user_agent', $options)
                ? $options['user_agent']
                : (app()->bound('request') ? mb_substr((string) request()->userAgent(), 0, 500) : null);

            AuditLog::query()->create([
                'staff_user_id' => $staffUserId,
                'patient_id' => isset($options['patient_id']) && $options['patient_id'] !== null
                    ? (int) $options['patient_id']
                    : (int) $locked->patient_id,
                'action' => $auditAction,
                'auditable_type' => Appointment::class,
                'auditable_id' => $locked->id,
                'ip_address' => $ipAddress,
                'user_agent' => $userAgent,
                'old_values' => $oldValues,
                'new_values' => $newValues,
            ]);

            return $this->outcome('cancelled', true, [
                'previous_status' => $previousStatus,
                'cancelled_payments' => (int) $cancelledPayments,
                'discount_redemptions_deleted' => (int) $deletedRedemptions,
            ]);
        });
    }

    private function statusValue(mixed $status): string
    {
        if ($status instanceof AppointmentStatus) {
            return $status->value;
        }

        if ($status instanceof \BackedEnum) {
            return (string) $status->value;
        }

        return (string) $status;
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array{status: string, cancelled: bool, already_cancelled: bool, blocked: bool, not_found: bool, message: ?string, previous_status: ?string, cancelled_payments: int, discount_redemptions_deleted: int}
     */
    private function outcome(string $status, bool $cancelled, array $extra = []): array
    {
        return array_merge([
            'status' => $status,
            'cancelled' => $cancelled,
            'already_cancelled' => false,
            'blocked' => false,
            'not_found' => $status === 'not_found',
            'message' => null,
            'previous_status' => null,
            'cancelled_payments' => 0,
            'discount_redemptions_deleted' => 0,
        ], $extra);
    }
}
