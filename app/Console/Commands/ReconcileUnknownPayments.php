<?php

namespace App\Console\Commands;

use App\Enums\AppointmentStatus;
use App\Enums\PaymentStatus;
use App\Models\Appointment;
use App\Models\AppointmentStatusHistory;
use App\Models\AuditLog;
use App\Models\Payment;
use App\Models\PaymentAttempt;
use App\Services\Booking\AppointmentStateMachine;
use App\Services\Booking\BookingLockHelper;
use App\Services\Booking\OnlineDiscountCalculator;
use App\Services\Payments\PaymentGatewayManager;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * J-03 — Reconcile pending/unknown online payments with the gateway.
 *
 * Payments left `pending` after an ambiguous callback result (network error,
 * HTTP 5xx, missing/mismatched amount — or a callback that never arrived) are
 * re-verified with the gateway in bounded batches:
 *
 *   - gateway says verified + appointment still payable  -> mark paid, confirm
 *     the appointment (pending -> confirmed/awaiting_call) and audit
 *     `payment.reconciled_paid`.
 *   - gateway says verified + appointment cancelled/expired -> record the paid
 *     transaction as late (money WAS taken), audit `payment.late_after_cancel`,
 *     and NEVER revive the cancelled appointment.
 *   - gateway says failed (definite) -> mark failed, audit `payment.reconciled_failed`.
 *   - gateway still ambiguous -> leave pending (updated_at touched for backoff)
 *     and audit `payment.reconciled_unknown` only when the error changed.
 *
 * Gateway HTTP calls always run OUTSIDE any DB transaction; row updates use a
 * short transaction with the canonical lock order
 * (patient -> service -> device -> doctor -> appointment -> payment -> attempt).
 *
 * Scheduled in routes/console.php every 10 minutes with withoutOverlapping().
 */
class ReconcileUnknownPayments extends Command
{
    protected $signature = 'taban:reconcile-unknown-payments
        {--minutes= : Only reconcile payments/attempts older than this many minutes (default from config payment.reconciliation.min_age_minutes)}
        {--limit= : Maximum number of payments per run (default from config payment.reconciliation.batch_size)}';

    protected $description = 'بررسی مجدد پرداخت‌های در انتظار/نامشخص با درگاه و ثبت نتیجه (reconciliation)';

    public function handle(
        PaymentGatewayManager $gateway,
        BookingLockHelper $locks,
        OnlineDiscountCalculator $discounts,
    ): int {
        $minutesOption = $this->option('minutes');
        $limitOption = $this->option('limit');

        $minutes = $minutesOption !== null
            ? (int) $minutesOption
            : (int) config('payment.reconciliation.min_age_minutes', 10);
        $limit = $limitOption !== null
            ? (int) $limitOption
            : (int) config('payment.reconciliation.batch_size', 50);

        $minutes = max(1, $minutes);
        $limit = max(1, min(500, $limit));
        $cutoff = now()->subMinutes($minutes);

        $payments = Payment::query()
            ->where(function ($query) use ($cutoff): void {
                $query->where(function ($pending) use ($cutoff): void {
                    $pending->where('status', PaymentStatus::PENDING->value)
                        ->whereNotNull('authority')
                        ->where('authority', '<>', '')
                        ->where('updated_at', '<=', $cutoff);
                })->orWhereHas('attempts', function ($attemptQuery) use ($cutoff): void {
                    $attemptQuery->where('status', PaymentAttempt::STATUS_UNKNOWN)
                        ->whereNotNull('authority')
                        ->where('authority', '<>', '')
                        ->where('updated_at', '<=', $cutoff);
                });
            })
            ->orderBy('id')
            ->limit($limit)
            ->get();

        $counts = [
            'checked' => 0,
            'paid' => 0,
            'late' => 0,
            'failed' => 0,
            'unknown' => 0,
            'skipped' => 0,
        ];

        foreach ($payments as $payment) {
            $counts['checked']++;

            try {
                $outcome = $this->reconcileOne($payment, $gateway, $locks, $discounts);
            } catch (\Throwable $exception) {
                report($exception);
                $outcome = 'skipped';
            }

            $counts[$outcome] = ($counts[$outcome] ?? 0) + 1;
            $this->line(sprintf('payment #%d: %s', (int) $payment->id, $outcome));
        }

        $this->info(sprintf(
            'reconcile done — checked:%d paid:%d late:%d failed:%d unknown:%d skipped:%d',
            $counts['checked'],
            $counts['paid'],
            $counts['late'],
            $counts['failed'],
            $counts['unknown'],
            $counts['skipped'],
        ));

        return self::SUCCESS;
    }

    private function reconcileOne(
        Payment $payment,
        PaymentGatewayManager $gateway,
        BookingLockHelper $locks,
        OnlineDiscountCalculator $discounts,
    ): string {
        // Gateway HTTP call OUTSIDE any transaction / without row locks.
        $result = $gateway->verify($payment);
        $verifyStatus = (string) ($result['status'] ?? PaymentGatewayManager::STATUS_UNKNOWN);

        if (! in_array($verifyStatus, [
            PaymentGatewayManager::STATUS_VERIFIED,
            PaymentGatewayManager::STATUS_FAILED,
            PaymentGatewayManager::STATUS_UNKNOWN,
        ], true)) {
            $verifyStatus = PaymentGatewayManager::STATUS_UNKNOWN;
        }

        $parent = $payment->appointment;
        $verifiedAuthority = trim((string) $payment->authority);
        $safeRaw = $gateway->sanitizeResponse(
            is_array($result['raw'] ?? null) ? $result['raw'] : [],
            ['authority' => $verifiedAuthority]
        );

        return DB::transaction(function () use ($payment, $parent, $result, $verifyStatus, $safeRaw, $verifiedAuthority, $gateway, $locks, $discounts): string {
            if ($parent !== null) {
                $locks->lockResources(
                    $parent->patient_id !== null ? (int) $parent->patient_id : null,
                    $parent->service_id !== null ? (int) $parent->service_id : null,
                    $parent->device_id !== null ? (int) $parent->device_id : null,
                    $parent->doctor_profile_id !== null ? (int) $parent->doctor_profile_id : null,
                );
            }

            $appointment = $parent !== null
                ? Appointment::query()->whereKey($parent->id)->lockForUpdate()->first()
                : null;

            $locked = Payment::query()->whereKey($payment->id)->lockForUpdate()->first();

            if ($locked === null) {
                return 'skipped';
            }

            $lockedStatus = $this->value($locked->status);

            if ($lockedStatus !== PaymentStatus::PENDING->value) {
                return 'skipped';
            }

            $currentAuthority = trim((string) $locked->authority);

            if ($currentAuthority === '' || $currentAuthority !== $verifiedAuthority) {
                // Authority rotated while we were talking to the gateway; the next
                // run will reconcile the new authority.
                return 'skipped';
            }

            $attempt = PaymentAttempt::query()
                ->where('payment_id', $locked->id)
                ->where('authority', $currentAuthority)
                ->orderByDesc('id')
                ->lockForUpdate()
                ->first();

            $response = is_array($locked->gateway_response) ? $locked->gateway_response : [];
            $verifyError = mb_substr((string) ($result['error'] ?? ''), 0, 100);
            $correlationId = mb_substr((string) ($result['correlation_id'] ?? ''), 0, 64);

            // ---------------------------------------------------------------
            // Still ambiguous: keep pending, back off, audit once per distinct error.
            // ---------------------------------------------------------------
            if ($verifyStatus === PaymentGatewayManager::STATUS_UNKNOWN) {
                $previousError = (string) ($response['reconcile_error'] ?? '');

                $response['verify_status'] = PaymentGatewayManager::STATUS_UNKNOWN;
                $response['verify'] = $safeRaw;
                $response['verify_error'] = $verifyError;
                $response['reconcile_error'] = $verifyError;
                $response['reconcile_correlation_id'] = $correlationId;
                $response['reconciled_at'] = now()->toDateTimeString();
                $locked->gateway_response = $response;
                $locked->save(); // touches updated_at -> natural backoff window

                $this->syncAttempt($attempt, PaymentAttempt::STATUS_UNKNOWN, $safeRaw, $verifyError, $correlationId);

                if ($previousError !== $verifyError) {
                    $this->audit('payment.reconciled_unknown', $locked, $appointment, [
                        'status' => $lockedStatus,
                        'previous_error' => $previousError !== '' ? $previousError : null,
                    ], [
                        'status' => $lockedStatus,
                        'error' => $verifyError,
                        'correlation_id' => $correlationId,
                        'source' => 'reconciliation',
                    ]);
                }

                return 'unknown';
            }

            // ---------------------------------------------------------------
            // Definite failure from gateway: mark failed (appointment holds are
            // left for appointments:release-holds / existing cancellation flows).
            // ---------------------------------------------------------------
            if ($verifyStatus === PaymentGatewayManager::STATUS_FAILED) {
                $response['verify_status'] = PaymentGatewayManager::STATUS_FAILED;
                $response['verify'] = $safeRaw;
                $response['verify_error'] = $verifyError;
                $response['reconcile_correlation_id'] = $correlationId;
                $response['reconciled_at'] = now()->toDateTimeString();
                $locked->status = PaymentStatus::FAILED;
                $locked->gateway_response = $response;
                $locked->save();

                $this->syncAttempt($attempt, PaymentAttempt::STATUS_FAILED, $safeRaw, $verifyError, $correlationId);

                $this->audit('payment.reconciled_failed', $locked, $appointment, [
                    'status' => $lockedStatus,
                ], [
                    'status' => PaymentStatus::FAILED->value,
                    'error' => $verifyError,
                    'correlation_id' => $correlationId,
                    'source' => 'reconciliation',
                    'appointment_id' => $appointment?->id,
                    'appointment_status' => $appointment !== null ? $this->value($appointment->status) : null,
                ]);

                return 'failed';
            }

            // ---------------------------------------------------------------
            // VERIFIED: gateway confirmed the exact amount.
            // ---------------------------------------------------------------
            $refId = isset($result['ref_id']) && $result['ref_id'] !== null
                ? mb_substr((string) $result['ref_id'], 0, 64)
                : null;
            $verifiedAmount = isset($result['verified_amount']) && is_numeric($result['verified_amount'])
                ? (int) round((float) $result['verified_amount'])
                : null;

            $appointmentStatus = $appointment !== null ? $this->value($appointment->status) : null;
            $holdExpired = $appointment !== null
                && $appointment->hold_expires_at !== null
                && $appointment->hold_expires_at->isPast();
            $isPayable = $appointment !== null
                && $appointmentStatus === AppointmentStatus::PENDING->value
                && ! $holdExpired;

            if (! $isPayable) {
                // Money WAS taken, but the appointment was cancelled/expired (or
                // is missing). Record it as paid, flag for manual review, and
                // NEVER revive the cancelled appointment.
                $response['verify_status'] = PaymentGatewayManager::STATUS_VERIFIED;
                $response['verify'] = $safeRaw;
                $response['reconcile_correlation_id'] = $correlationId;
                $response['reconciled_at'] = now()->toDateTimeString();
                $response['late_payment_after_cancel'] = true;
                $response['late_payment_detected_at'] = now()->toDateTimeString();
                $response['appointment_status_at_verify'] = $appointmentStatus ?? 'missing';

                $locked->status = PaymentStatus::PAID;
                $locked->paid_at = $locked->paid_at ?? now();
                $locked->ref_id = $refId;
                $locked->gateway_transaction_id = $refId;
                $locked->gateway_response = $response;
                $locked->save();

                $this->syncAttempt($attempt, PaymentAttempt::STATUS_PAID, $safeRaw, null, $correlationId, $refId);

                $this->audit('payment.late_after_cancel', $locked, $appointment, [
                    'status' => $lockedStatus,
                ], [
                    'status' => PaymentStatus::PAID->value,
                    'ref_id' => $refId,
                    'verified_amount' => $verifiedAmount,
                    'amount' => (int) round((float) $locked->amount),
                    'currency' => $locked->currency,
                    'correlation_id' => $correlationId,
                    'appointment_id' => $appointment?->id,
                    'appointment_status' => $appointmentStatus,
                    'late_payment_after_cancel' => true,
                    'source' => 'reconciliation',
                ]);

                return 'late';
            }

            // Still payable: mark paid + confirm the appointment atomically.
            $appointment->loadMissing(['service' => static fn ($q) => $q->withTrashed()]);
            $service = $appointment->service;
            $requiresPhoneCall = $service !== null && (bool) $service->requires_phone_call;
            $targetStatus = $requiresPhoneCall ? AppointmentStatus::AWAITING_CALL : AppointmentStatus::CONFIRMED;

            AppointmentStateMachine::assertTransition($appointmentStatus, $targetStatus);

            $response['verify_status'] = PaymentGatewayManager::STATUS_VERIFIED;
            $response['verify'] = $safeRaw;
            $response['reconcile_correlation_id'] = $correlationId;
            $response['reconciled_at'] = now()->toDateTimeString();

            $locked->status = PaymentStatus::PAID;
            $locked->paid_at = now();
            $locked->ref_id = $refId;
            $locked->gateway_transaction_id = $refId;
            $locked->gateway_response = $response;
            $locked->save();

            $this->syncAttempt($attempt, PaymentAttempt::STATUS_PAID, $safeRaw, null, $correlationId, $refId);

            $appointment->status = $targetStatus;

            if ($requiresPhoneCall) {
                $appointment->phone_call_completed = false;
                $appointment->hold_expires_at = null;
            } else {
                $appointment->confirmed_at = $appointment->confirmed_at ?? now();
                $appointment->hold_expires_at = null;
            }

            $appointment->save();
            $newAppointmentStatus = $targetStatus->value;

            AppointmentStatusHistory::query()->create([
                'appointment_id' => $appointment->id,
                'old_status' => $appointmentStatus,
                'new_status' => $newAppointmentStatus,
                'changed_by_staff_user_id' => null,
                'note' => 'تأیید پرداخت آنلاین از طریق بررسی مجدد (reconciliation) — کد پیگیری: ' . (string) ($refId ?? '—'),
            ]);

            $appointment->setRelation('service', $service);
            $appointment->load('patient');
            $discounts->ensureRecordedForAppointment($appointment);

            $this->audit('payment.reconciled_paid', $locked, $appointment, [
                'status' => $lockedStatus,
            ], [
                'status' => PaymentStatus::PAID->value,
                'ref_id' => $refId,
                'verified_amount' => $verifiedAmount,
                'amount' => (int) round((float) $locked->amount),
                'currency' => $locked->currency,
                'correlation_id' => $correlationId,
                'appointment_id' => $appointment->id,
                'appointment_status' => $newAppointmentStatus,
                'source' => 'reconciliation',
            ]);

            return 'paid';
        });
    }

    /**
     * @param  array<string, scalar|null>  $safeRaw
     */
    private function syncAttempt(
        ?PaymentAttempt $attempt,
        string $status,
        array $safeRaw,
        ?string $verifyError,
        string $correlationId,
        ?string $refId = null,
    ): void {
        if ($attempt === null) {
            return;
        }

        $attempt->status = $status;
        $response = is_array($attempt->gateway_response) ? $attempt->gateway_response : [];
        $response['verify'] = $safeRaw;

        if ($verifyError !== null) {
            $response['verify_error'] = $verifyError;
        }

        if ($correlationId !== '') {
            $response['verify_correlation_id'] = $correlationId;
        }

        if ($refId !== null) {
            $response['ref_id'] = $refId;
        }

        $attempt->gateway_response = $response;
        $attempt->save();
    }

    /**
     * @param  array<string, mixed>  $oldValues
     * @param  array<string, mixed>  $newValues
     */
    private function audit(string $action, Payment $payment, ?Appointment $appointment, array $oldValues, array $newValues): void
    {
        AuditLog::query()->create([
            'staff_user_id' => null,
            'patient_id' => $appointment?->patient_id,
            'action' => $action,
            'auditable_type' => Payment::class,
            'auditable_id' => $payment->id,
            'ip_address' => null,
            'user_agent' => 'console:taban:reconcile-unknown-payments',
            'old_values' => $oldValues,
            'new_values' => $newValues,
        ]);
    }

    private function value(mixed $value): string
    {
        return $value instanceof \BackedEnum ? (string) $value->value : (string) $value;
    }
}
