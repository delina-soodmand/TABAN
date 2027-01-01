<?php

namespace App\Console\Commands;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Services\Booking\AppointmentCancellationService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Cancels unpaid online-booking holds whose hold_expires_at has passed.
 *
 * Signature: appointments:release-holds
 * Schedule:  routes/console.php -> Schedule::command('appointments:release-holds')->everyMinute();
 *
 * Every expired hold is cancelled through the central
 * AppointmentCancellationService, which atomically (inside one transaction,
 * with canonical row locks patient -> service -> device -> doctor -> appointment):
 *   - re-checks that the appointment is STILL pending (a payment confirmed
 *     concurrently is never cancelled) and that hold_expires_at is in the past;
 *   - status = cancelled, cancellation_reason = 'hold_expired', hold_expires_at = null
 *   - appointment_status_histories row (changed_by_staff_user_id = null)
 *   - pending payments -> cancelled
 *   - discount_redemptions rows removed (frees usage limits)
 *   - temporary referral file removed from the private disk
 *   - audit_logs row (action = appointment.hold_expired)
 */
class ReleaseExpiredHolds extends Command
{
    protected $signature = 'appointments:release-holds';

    protected $description = 'آزادسازی نوبت‌های آنلاین پرداخت‌نشده‌ای که مهلت نگه‌داشتن آن‌ها (hold_expires_at) تمام شده است';

    public function __construct(private readonly AppointmentCancellationService $cancellations)
    {
        parent::__construct();
    }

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

                        // Central cancellation service: locks canonical order,
                        // re-checks the locked status, cancels pending payments,
                        // deletes the temporary referral file and frees the
                        // discount quota, then writes history + audit log.
                        $outcome = $this->cancellations->cancel($appointment, [
                            'staff_user_id' => null,
                            'reason' => 'hold_expired',
                            'note' => 'آزادسازی خودکار: مهلت پرداخت منقضی شد',
                            'allowed_from' => [AppointmentStatus::PENDING->value],
                            'audit_action' => 'appointment.hold_expired',
                            'audit_old_values' => ['status' => AppointmentStatus::PENDING->value],
                            'audit_new_values' => [
                                'cancelled_by' => 'system:release-expired-holds',
                            ],
                            'patient_id' => (int) $appointment->patient_id,
                            'ip_address' => null,
                            'user_agent' => 'console:appointments:release-holds',
                            'delete_referral_file' => true,
                            'delete_discount_redemptions' => true,
                        ]);

                        return (bool) ($outcome['cancelled'] ?? false);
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
