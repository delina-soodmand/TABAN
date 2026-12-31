<?php

namespace App\Console\Commands;

use App\Enums\AppointmentStatus;
use App\Enums\PaymentStatus;
use App\Models\Appointment;
use App\Models\AppointmentStatusHistory;
use App\Models\AuditLog;
use App\Models\DiscountRedemption;
use App\Models\Payment;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Cancels unpaid online-booking holds whose hold_expires_at has passed.
 *
 * Signature: appointments:release-holds
 * Schedule:  routes/console.php -> Schedule::command('appointments:release-holds')->everyMinute();
 *
 * For each expired pending appointment:
 *   - status = cancelled, cancellation_reason = 'hold_expired', hold_expires_at = null
 *   - appointment_status_histories row (changed_by_staff_user_id = null)
 *   - pending payments -> cancelled
 *   - discount_redemptions row removed (frees usage limits)
 *   - temporary referral file removed from the private disk
 *   - audit_logs row (action = appointment.hold_expired)
 */
class ReleaseExpiredHolds extends Command
{
    protected $signature = 'appointments:release-holds';

    protected $description = 'آزادسازی نوبت‌های آنلاین پرداخت‌نشده‌ای که مهلت نگه‌داشتن آن‌ها (hold_expires_at) تمام شده است';

    public function handle(): int
    {
        $released = 0;

        Appointment::query()
            ->where('status', AppointmentStatus::PENDING->value)
            ->whereNotNull('hold_expires_at')
            ->where('hold_expires_at', '<', now())
            ->select('id')
            ->chunkById(100, function ($rows) use (&$released): void {
                foreach ($rows as $row) {
                    $didRelease = DB::transaction(function () use ($row): bool {
                        $appointment = Appointment::query()
                            ->whereKey($row->id)
                            ->lockForUpdate()
                            ->first();

                        if ($appointment === null) {
                            return false;
                        }

                        $status = $appointment->status instanceof \BackedEnum
                            ? (string) $appointment->status->value
                            : (string) $appointment->status;

                        if ($status !== AppointmentStatus::PENDING->value) {
                            return false;
                        }

                        if ($appointment->hold_expires_at === null || $appointment->hold_expires_at->isFuture()) {
                            return false;
                        }

                        $appointment->status = AppointmentStatus::CANCELLED;
                        $appointment->cancelled_at = now();
                        $appointment->cancelled_by_staff_user_id = null;
                        $appointment->cancellation_reason = 'hold_expired';
                        $appointment->hold_expires_at = null;
                        $appointment->save();

                        AppointmentStatusHistory::query()->create([
                            'appointment_id' => $appointment->id,
                            'old_status' => AppointmentStatus::PENDING->value,
                            'new_status' => AppointmentStatus::CANCELLED->value,
                            'changed_by_staff_user_id' => null,
                            'note' => 'آزادسازی خودکار: مهلت پرداخت منقضی شد',
                        ]);

                        $cancelledPayments = Payment::query()
                            ->where('appointment_id', $appointment->id)
                            ->where('status', PaymentStatus::PENDING->value)
                            ->update(['status' => PaymentStatus::CANCELLED->value]);

                        DiscountRedemption::query()->where('appointment_id', $appointment->id)->delete();

                        AuditLog::query()->create([
                            'staff_user_id' => null,
                            'patient_id' => $appointment->patient_id,
                            'action' => 'appointment.hold_expired',
                            'auditable_type' => Appointment::class,
                            'auditable_id' => $appointment->id,
                            'ip_address' => null,
                            'user_agent' => 'console:appointments:release-holds',
                            'old_values' => ['status' => AppointmentStatus::PENDING->value],
                            'new_values' => [
                                'status' => AppointmentStatus::CANCELLED->value,
                                'cancellation_reason' => 'hold_expired',
                                'cancelled_payments' => (int) $cancelledPayments,
                                'booking_code' => $appointment->booking_code,
                            ],
                        ]);

                        // Free the temporary referral upload (private disk only).
                        $referralPath = $appointment->referral_file_path;

                        if ($referralPath !== null && $referralPath !== '') {
                            Storage::disk('private')->delete($referralPath);
                            $appointment->referral_file_path = null;
                            $appointment->save();
                        }

                        return true;
                    });

                    if ($didRelease) {
                        $released++;
                    }
                }
            });

        $this->info('Released expired booking holds: ' . $released);

        return self::SUCCESS;
    }
}
