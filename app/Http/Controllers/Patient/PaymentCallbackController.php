<?php

namespace App\Http\Controllers\Patient;

use App\Enums\AppointmentStatus;
use App\Enums\PaymentStatus;
use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\AppointmentStatusHistory;
use App\Models\AuditLog;
use App\Models\Payment;
use App\Models\PaymentAttempt;
use App\Services\Booking\AppointmentCancellationService;
use App\Services\Booking\AppointmentStateMachine;
use App\Services\Booking\BookingLockHelper;
use App\Services\Booking\OnlineDiscountCalculator;
use App\Services\Payments\PaymentGatewayManager;
use App\Support\JalaliDate;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Payment gateway callback (GET /panel/payments/callback?Authority=...&Status=OK|NOK)
 * plus the local/testing sandbox simulator endpoints.
 *
 * J-01 — Session-independent callback:
 *   The route lives OUTSIDE auth:patient + patient.session. The Payment (or its
 *   PaymentAttempt) is looked up strictly by `authority` from the database and
 *   its relationship with the Appointment is validated server-side. The result
 *   view renders cleanly with or without a patient session (guest layout +
 *   «بازگشت به ورود / پیگیری نوبت» button when logged out).
 *
 * C-03 — Never trust the browser's Status=NOK:
 *   verify() is ALWAYS called with the gateway, whatever the callback status is.
 *   Only a definite `failed` from the gateway marks the payment failed/cancels
 *   the hold; an ambiguous/transport result stays `unknown` (payment pending).
 *
 * Hardened flow:
 *   1. Load payment by `authority` (never by session) and validate ownership /
 *      appointment relation WITHOUT holding row locks. Already-paid payments are
 *      returned idempotently without calling the gateway again.
 *   2. Call gateway verify() over HTTP OUTSIDE any DB transaction.
 *   3. Open a SHORT DB::transaction and re-lock in canonical order
 *      (patient -> service -> device -> doctor -> appointment -> payment -> attempt),
 *      then re-check the *current* state:
 *        - verified + appointment still payable (pending and not expired):
 *          mark paid, transition pending -> confirmed/awaiting_call, write
 *          history + discount redemption + audit payment.paid.
 *        - verified + appointment cancelled/expired/no longer pending:
 *          NEVER revive the appointment; still record the payment as paid
 *          (money WAS taken) with gateway_response.late_payment_after_cancel,
 *          audit payment.late_after_cancel, and tell the patient to contact
 *          reception (011-33032510) for manual review/refund.
 *        - unknown (timeout / network error / 5xx / missing or mismatched
 *          verified amount): leave the payment pending and the appointment
 *          untouched, audit payment.verify_unknown, show «در حال بررسی».
 *        - failed (definite gateway decline/cancel): mark payment failed and
 *          cancel only a still-pending appointment through
 *          AppointmentCancellationService.
 */
class PaymentCallbackController extends Controller
{
    private const LATE_MESSAGE = 'پرداخت شما در درگاه انجام شد، اما این نوبت پیش‌تر لغو شده یا مهلت پرداخت آن به پایان رسیده است. مبلغ کسرشده توسط پذیرش تابان بررسی و در صورت نیاز مسترد می‌شود؛ لطفاً برای هماهنگی با پذیرش تابان به شماره 011-33032510 تماس بگیرید.';

    private const PENDING_MESSAGE = 'وضعیت پرداخت تراکنش شما در حال بررسی است؛ اگر مبلغی از حساب شما کسر شده باشد، نتیجه تا دقایقی دیگر ثبت می‌شود. نیازی به پرداخت مجدد نیست و می‌توانید وضعیت را از بخش «پرداخت‌ها» پیگیری کنید.';

    public function __construct(
        private readonly PaymentGatewayManager $gateway,
        private readonly OnlineDiscountCalculator $discounts,
        private readonly AppointmentCancellationService $cancellations,
        private readonly BookingLockHelper $locks,
    ) {
    }

    public function handle(Request $request): View|RedirectResponse
    {
        $authority = trim((string) $request->query('Authority', $request->input('Authority', '')));
        $status = strtoupper(trim((string) $request->query('Status', $request->input('Status', ''))));

        if ($authority === '' || mb_strlen($authority) > 100) {
            return $this->resultView('failure', null, 'پاسخ درگاه پرداخت معتبر نیست.', false);
        }

        // Step 1: resolve strictly by authority from the DB (session-independent).
        $attempt = PaymentAttempt::query()->where('authority', $authority)->first();

        $paymentQuery = static function () {
            return Payment::query()->with([
                'appointment' => static function ($q): void {
                    $q->with([
                        'service' => static fn ($sq) => $sq->withTrashed(),
                        'clinic_branch',
                    ]);
                },
            ]);
        };

        $payment = null;

        if ($attempt !== null) {
            $payment = $paymentQuery()->find((int) $attempt->payment_id);
        }

        if ($payment === null) {
            $payment = $paymentQuery()->where('authority', $authority)->first();
        }

        if ($payment === null && $attempt !== null) {
            // The attempt exists but its payment was purged: do not leak anything.
            abort(404);
        }

        if ($payment === null) {
            abort(404);
        }

        $appointment = $payment->appointment;

        if ($appointment === null) {
            return $this->resultView('failure', $payment, 'نوبت مرتبط با این پرداخت پیدا نشد.', false);
        }

        // If a patient happens to be signed in on this browser, never let them
        // read or trigger another patient's transaction.
        $loggedInPatientId = Auth::guard('patient')->id();

        if ($loggedInPatientId !== null && (int) $appointment->patient_id !== (int) $loggedInPatientId) {
            abort(404);
        }

        $currentStatus = $this->paymentStatusValue($payment);

        // Idempotent: already paid — show the result again, change nothing.
        if ($currentStatus === PaymentStatus::PAID->value) {
            $isLate = $this->isLatePayment($payment);

            return $this->resultView(
                $isLate ? 'late' : 'success',
                $payment,
                $isLate ? self::LATE_MESSAGE : 'این پرداخت قبلاً با موفقیت انجام شده است.',
                true
            );
        }

        // Step 2 (C-03): ALWAYS verify with the gateway — even when the browser
        // reports Status=NOK or omits it. Never blind-fail a possibly paid transaction.
        $verified = $this->gateway->verify($payment, [
            'Authority' => $authority,
            'Status' => $status,
        ]);

        $verifyStatus = (string) ($verified['status'] ?? PaymentGatewayManager::STATUS_UNKNOWN);

        if (! in_array($verifyStatus, [
            PaymentGatewayManager::STATUS_VERIFIED,
            PaymentGatewayManager::STATUS_FAILED,
            PaymentGatewayManager::STATUS_UNKNOWN,
        ], true)) {
            $verifyStatus = PaymentGatewayManager::STATUS_UNKNOWN;
        }

        $safeRaw = $this->gateway->sanitizeResponse(
            is_array($verified['raw'] ?? null) ? $verified['raw'] : [],
            ['authority' => $authority]
        );

        // Step 3: short transaction, canonical lock order, re-check current state.
        $outcome = DB::transaction(function () use ($payment, $attempt, $verified, $verifyStatus, $safeRaw): array {
            $preloaded = $payment->appointment;

            if ($preloaded !== null) {
                $this->locks->lockResources(
                    $preloaded->patient_id !== null ? (int) $preloaded->patient_id : null,
                    $preloaded->service_id !== null ? (int) $preloaded->service_id : null,
                    $preloaded->device_id !== null ? (int) $preloaded->device_id : null,
                    $preloaded->doctor_profile_id !== null ? (int) $preloaded->doctor_profile_id : null,
                );
            }

            $appointment = $preloaded !== null
                ? Appointment::query()->whereKey($preloaded->id)->lockForUpdate()->first()
                : null;

            $locked = Payment::query()->whereKey($payment->id)->lockForUpdate()->first();
            $lockedAttempt = $attempt !== null
                ? PaymentAttempt::query()->whereKey($attempt->id)->lockForUpdate()->first()
                : null;

            if ($locked === null) {
                return ['status' => 'failure', 'message' => 'پرداخت پیدا نشد.', 'already_paid' => false];
            }

            $lockedStatus = $this->paymentStatusValue($locked);

            if ($lockedStatus === PaymentStatus::PAID->value) {
                if ($lockedAttempt !== null && $lockedAttempt->statusValue() !== PaymentAttempt::STATUS_PAID) {
                    $lockedAttempt->status = PaymentAttempt::STATUS_PAID;
                    $lockedAttempt->save();
                }

                $isLate = $this->isLatePayment($locked);

                return [
                    'status' => $isLate ? 'late' : 'success',
                    'message' => $isLate ? self::LATE_MESSAGE : 'این پرداخت قبلاً با موفقیت انجام شده است.',
                    'already_paid' => true,
                ];
            }

            if ($appointment === null) {
                return ['status' => 'failure', 'message' => 'نوبت مرتبط با این پرداخت پیدا نشد.', 'already_paid' => false];
            }

            $appointment->loadMissing(['service' => static fn ($q) => $q->withTrashed()]);
            $appointmentStatus = $this->appointmentStatusValue($appointment);
            $response = is_array($locked->gateway_response) ? $locked->gateway_response : [];
            $verifyError = mb_substr((string) ($verified['error'] ?? ''), 0, 100);
            $correlationId = mb_substr((string) ($verified['correlation_id'] ?? ''), 0, 64);

            // -----------------------------------------------------------------
            // UNKNOWN: network/timeout/5xx/missing amount — do NOT fail the
            // payment and do NOT cancel the appointment. Reconciliation/retry
            // will resolve it safely.
            // -----------------------------------------------------------------
            if ($verifyStatus === PaymentGatewayManager::STATUS_UNKNOWN) {
                $response['verify_status'] = PaymentGatewayManager::STATUS_UNKNOWN;
                $response['verify'] = $safeRaw;
                $response['verify_error'] = $verifyError;
                $response['verify_correlation_id'] = $correlationId;
                $response['verify_unknown_at'] = now()->toDateTimeString();
                $locked->gateway_response = $response;
                $locked->save();

                $this->syncAttempt($lockedAttempt, PaymentAttempt::STATUS_UNKNOWN, $safeRaw, $verifyError, $correlationId);

                AuditLog::query()->create([
                    'staff_user_id' => null,
                    'patient_id' => $appointment->patient_id,
                    'action' => 'payment.verify_unknown',
                    'auditable_type' => Payment::class,
                    'auditable_id' => $locked->id,
                    'ip_address' => request()->ip(),
                    'user_agent' => mb_substr((string) request()->userAgent(), 0, 500),
                    'old_values' => ['status' => $lockedStatus],
                    'new_values' => [
                        'status' => $lockedStatus,
                        'error' => $verifyError,
                        'correlation_id' => $correlationId,
                        'appointment_id' => $appointment->id,
                        'appointment_status' => $appointmentStatus,
                    ],
                ]);

                return [
                    'status' => 'pending',
                    'message' => self::PENDING_MESSAGE,
                    'already_paid' => false,
                ];
            }

            // -----------------------------------------------------------------
            // FAILED: definite gateway decline/cancel (only when gateway verify
            // explicitly says failed — never from the browser Status param).
            // -----------------------------------------------------------------
            if ($verifyStatus === PaymentGatewayManager::STATUS_FAILED) {
                $response['verify_status'] = PaymentGatewayManager::STATUS_FAILED;
                $response['verify'] = $safeRaw;
                $response['verify_error'] = $verifyError;
                $response['verify_correlation_id'] = $correlationId;
                $locked->status = PaymentStatus::FAILED;
                $locked->gateway_response = $response;
                $locked->save();

                $this->syncAttempt($lockedAttempt, PaymentAttempt::STATUS_FAILED, $safeRaw, $verifyError, $correlationId);

                if ($appointmentStatus === AppointmentStatus::PENDING->value) {
                    $this->cancellations->cancel($appointment, [
                        'staff_user_id' => null,
                        'reason' => 'payment_failed',
                        'note' => 'پرداخت آنلاین ناموفق بود یا توسط کاربر لغو شد',
                        'allowed_from' => [AppointmentStatus::PENDING->value],
                        'audit_action' => 'appointment.cancelled',
                        'audit_old_values' => ['status' => AppointmentStatus::PENDING->value],
                        'audit_new_values' => [
                            'cancelled_by' => 'payment_gateway',
                            'payment_id' => $locked->id,
                        ],
                        'patient_id' => $appointment->patient_id,
                        'ip_address' => request()->ip(),
                        'user_agent' => mb_substr((string) request()->userAgent(), 0, 500),
                    ]);
                }

                AuditLog::query()->create([
                    'staff_user_id' => null,
                    'patient_id' => $appointment->patient_id,
                    'action' => 'payment.failed',
                    'auditable_type' => Payment::class,
                    'auditable_id' => $locked->id,
                    'ip_address' => request()->ip(),
                    'user_agent' => mb_substr((string) request()->userAgent(), 0, 500),
                    'old_values' => ['status' => $lockedStatus],
                    'new_values' => [
                        'status' => PaymentStatus::FAILED->value,
                        'error' => $verifyError,
                        'correlation_id' => $correlationId,
                        'appointment_id' => $appointment->id,
                    ],
                ]);

                return [
                    'status' => 'failure',
                    'message' => 'پرداخت ناموفق بود یا از سوی شما لغو شد. مبلغی از حساب شما کسر نشده است.',
                    'already_paid' => false,
                ];
            }

            // -----------------------------------------------------------------
            // VERIFIED: gateway confirmed the exact amount.
            // -----------------------------------------------------------------
            $response['verify_status'] = PaymentGatewayManager::STATUS_VERIFIED;
            $response['verify'] = $safeRaw;
            $response['verify_correlation_id'] = $correlationId;
            $refId = $verified['ref_id'];
            $verifiedAmount = $verified['verified_amount'];
            $safeRefId = $refId !== null ? mb_substr((string) $refId, 0, 64) : null;

            $holdExpired = $appointment->hold_expires_at !== null && $appointment->hold_expires_at->isPast();
            $isPayable = $appointmentStatus === AppointmentStatus::PENDING->value && ! $holdExpired;

            if (! $isPayable) {
                // Money WAS actually taken, but the appointment was cancelled or
                // its hold expired while the patient was on the gateway page.
                // Record the payment as paid (never lose the money!) and flag it
                // for manual review — DO NOT revive the appointment.
                $response['late_payment_after_cancel'] = true;
                $response['late_payment_detected_at'] = now()->toDateTimeString();
                $response['appointment_status_at_verify'] = $appointmentStatus;

                $locked->status = PaymentStatus::PAID;
                $locked->paid_at = now();
                $locked->ref_id = $safeRefId;
                $locked->gateway_transaction_id = $safeRefId;
                $locked->gateway_response = $response;
                $locked->save();

                $this->syncAttempt($lockedAttempt, PaymentAttempt::STATUS_PAID, $safeRaw, null, $correlationId, $safeRefId);

                AuditLog::query()->create([
                    'staff_user_id' => null,
                    'patient_id' => $appointment->patient_id,
                    'action' => 'payment.late_after_cancel',
                    'auditable_type' => Payment::class,
                    'auditable_id' => $locked->id,
                    'ip_address' => request()->ip(),
                    'user_agent' => mb_substr((string) request()->userAgent(), 0, 500),
                    'old_values' => ['status' => $lockedStatus],
                    'new_values' => [
                        'status' => PaymentStatus::PAID->value,
                        'ref_id' => $safeRefId,
                        'verified_amount' => $verifiedAmount !== null ? (int) round((float) $verifiedAmount) : null,
                        'amount' => (int) round((float) $locked->amount),
                        'currency' => $locked->currency,
                        'appointment_id' => $appointment->id,
                        'appointment_status' => $appointmentStatus,
                        'late_payment_after_cancel' => true,
                    ],
                ]);

                return [
                    'status' => 'late',
                    'message' => self::LATE_MESSAGE,
                    'already_paid' => false,
                ];
            }

            // Still payable: mark paid and move pending -> confirmed/awaiting_call.
            $service = $appointment->service;
            $requiresPhoneCall = $service !== null && (bool) $service->requires_phone_call;
            $targetStatus = $requiresPhoneCall ? AppointmentStatus::AWAITING_CALL : AppointmentStatus::CONFIRMED;

            AppointmentStateMachine::assertTransition($appointmentStatus, $targetStatus);

            $locked->status = PaymentStatus::PAID;
            $locked->paid_at = now();
            $locked->ref_id = $safeRefId;
            $locked->gateway_transaction_id = $safeRefId;
            $locked->gateway_response = $response;
            $locked->save();

            $this->syncAttempt($lockedAttempt, PaymentAttempt::STATUS_PAID, $safeRaw, null, $correlationId, $safeRefId);

            $appointment->status = $targetStatus;

            if ($requiresPhoneCall) {
                $appointment->phone_call_completed = false;
                $appointment->hold_expires_at = null;
            } else {
                $appointment->confirmed_at = $appointment->confirmed_at ?? now();
                $appointment->hold_expires_at = null;
            }

            $appointment->save();
            $newStatus = $targetStatus->value;

            AppointmentStatusHistory::query()->create([
                'appointment_id' => $appointment->id,
                'old_status' => $appointmentStatus,
                'new_status' => $newStatus,
                'changed_by_staff_user_id' => null,
                'note' => 'پرداخت آنلاین با موفقیت تأیید شد (کد پیگیری: ' . (string) ($safeRefId ?? '—') . ')',
            ]);

            $appointment->setRelation('service', $service);
            $appointment->load('patient');
            $this->discounts->ensureRecordedForAppointment($appointment);

            AuditLog::query()->create([
                'staff_user_id' => null,
                'patient_id' => $appointment->patient_id,
                'action' => 'payment.paid',
                'auditable_type' => Payment::class,
                'auditable_id' => $locked->id,
                'ip_address' => request()->ip(),
                'user_agent' => mb_substr((string) request()->userAgent(), 0, 500),
                'old_values' => ['status' => $lockedStatus],
                'new_values' => [
                    'status' => PaymentStatus::PAID->value,
                    'ref_id' => $safeRefId,
                    'verified_amount' => $verifiedAmount !== null ? (int) round((float) $verifiedAmount) : null,
                    'amount' => (int) round((float) $locked->amount),
                    'currency' => $locked->currency,
                    'appointment_id' => $appointment->id,
                    'appointment_status' => $newStatus,
                ],
            ]);

            return [
                'status' => 'success',
                'message' => $requiresPhoneCall
                    ? 'پرداخت با موفقیت انجام شد؛ پذیرش تابان برای هماهنگی نهایی با شما تماس می‌گیرد.'
                    : 'پرداخت با موفقیت انجام شد و نوبت شما تأیید گردید.',
                'already_paid' => false,
            ];
        });

        $fresh = Payment::query()
            ->with(['appointment.service' => static fn ($q) => $q->withTrashed(), 'appointment.clinic_branch'])
            ->find($payment->id);

        if ($fresh === null) {
            return $this->resultView('failure', null, 'پرداخت پیدا نشد.', false);
        }

        return $this->resultView($outcome['status'], $fresh, (string) $outcome['message'], (bool) ($outcome['already_paid'] ?? false));
    }

    /**
     * GET /panel/payments/sandbox/{payment} — local/testing simulator page.
     */
    public function sandbox(Request $request, int $payment): View
    {
        if (! $this->gateway->isSandbox()) {
            abort(404);
        }

        $model = $this->ownedPayment($payment);

        return view('patient.payments.sandbox', [
            'payment' => $model,
            'appointment' => $model->appointment,
            'amountLabel' => Money::tomanLabel($model->amount),
            'authority' => $model->authority,
            'serviceName' => $model->appointment?->service?->name ?? 'خدمت تصویربرداری',
            'bookingCode' => $model->appointment?->booking_code ?? '—',
        ]);
    }

    /**
     * POST /panel/payments/sandbox/{payment}/complete — simulates the bank round-trip.
     */
    public function sandboxComplete(Request $request, int $payment): RedirectResponse
    {
        if (! $this->gateway->isSandbox()) {
            abort(404);
        }

        $model = $this->ownedPayment($payment);

        if ($model->authority === null || $model->authority === '') {
            return redirect()->route('patient.payments.index')
                ->with('error', 'ابتدا دکمه «ادامه پرداخت» را بزنید تا تراکنش درگاه ساخته شود.');
        }

        $choice = (string) $request->input('choice', 'fail');
        $status = $choice === 'success' ? 'OK' : 'NOK';

        return redirect()->route('patient.payments.callback', [
            'Authority' => $model->authority,
            'Status' => $status,
        ]);
    }

    private function ownedPayment(int $payment): Payment
    {
        $patientId = (int) Auth::guard('patient')->id();

        $model = Payment::query()
            ->whereKey($payment)
            ->whereHas('appointment', static function (Builder $q) use ($patientId): void {
                $q->where('patient_id', $patientId);
            })
            ->with(['appointment.service' => static fn ($q) => $q->withTrashed(), 'appointment.clinic_branch'])
            ->first();

        if ($model === null) {
            abort(404);
        }

        return $model;
    }

    /**
     * Update the matching payment attempt (if any) with a bounded, sanitized payload.
     *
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

    private function paymentStatusValue(Payment $payment): string
    {
        $status = $payment->status;

        return $status instanceof \BackedEnum ? (string) $status->value : (string) $status;
    }

    private function appointmentStatusValue(Appointment $appointment): string
    {
        $status = $appointment->status;

        return $status instanceof \BackedEnum ? (string) $status->value : (string) $status;
    }

    private function isLatePayment(Payment $payment): bool
    {
        $response = is_array($payment->gateway_response) ? $payment->gateway_response : [];

        return (bool) ($response['late_payment_after_cancel'] ?? false);
    }

    private function resultView(string $status, ?Payment $payment, string $message, bool $alreadyPaid): View
    {
        $appointment = $payment?->appointment;
        $resultKey = in_array($status, ['success', 'late', 'pending'], true) ? $status : 'failure';
        $patientLoggedIn = Auth::guard('patient')->check();

        return view('patient.payments.result', [
            'result' => $resultKey,
            'message' => $message,
            'alreadyPaid' => $alreadyPaid,
            'layout' => $patientLoggedIn ? 'patient.layouts.master' : 'patient.layouts.auth',
            'patientLoggedIn' => $patientLoggedIn,
            'paymentId' => $payment?->id,
            'amountLabel' => $payment !== null ? Money::tomanLabel($payment->amount) : null,
            'refId' => $payment?->ref_id,
            'paidAtLabel' => $payment?->paid_at !== null
                ? JalaliDate::label($payment->paid_at, 'l j F Y') . ' — ' . JalaliDate::time($payment->paid_at)
                : null,
            'serviceName' => $appointment?->service?->name ?? 'خدمت تصویربرداری',
            'bookingCode' => $appointment?->booking_code,
            'appointmentStatus' => $appointment?->status,
            'startsAtLabel' => $appointment?->starts_at !== null
                ? JalaliDate::label($appointment->starts_at, 'l j F Y') . ' — ساعت ' . JalaliDate::time($appointment->starts_at)
                : null,
            'branchName' => $appointment?->clinic_branch?->name ?? 'شعبه تابان',
        ]);
    }
}
