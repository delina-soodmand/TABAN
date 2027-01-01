<?php

namespace App\Http\Controllers\Patient;

use App\Enums\AppointmentStatus;
use App\Enums\PaymentStatus;
use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\Payment;
use App\Models\PaymentAttempt;
use App\Services\Booking\AppointmentCancellationService;
use App\Services\Booking\BookingLockHelper;
use App\Services\Payments\PaymentGatewayManager;
use App\Support\ClinicSettings;
use App\Support\JalaliDate;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Patient payments list + "pay / continue payment" gateway hand-off.
 *
 * View contract (resources/views/patient/payments/index.blade.php):
 *   $payments, $summary
 *
 * Amounts are read from payments.amount (server-side snapshot) — never from
 * the request. Each payment belongs to an appointment of the logged-in
 * patient; anything else returns 404.
 *
 * v2 Track 1 (C-01 / C-02 / M-01 / J-04):
 *   pay() locks the Payment briefly (canonical lock order), re-uses an active
 *   PaymentAttempt when one exists (idempotent double-click!), or commits a
 *   new `initiating` attempt row BEFORE calling the gateway over HTTP (never
 *   inside a DB transaction). The returned authority is then saved on BOTH
 *   payment_attempts and payments in one short transaction.
 */
class PaymentController extends Controller
{
    public function __construct(
        private readonly PaymentGatewayManager $gateway,
        private readonly AppointmentCancellationService $cancellations,
        private readonly BookingLockHelper $locks,
    ) {
    }

    public function index(Request $request): View
    {
        $patientId = (int) Auth::guard('patient')->id();
        $showPrices = ClinicSettings::showServicePrices();
        $depositOnly = ClinicSettings::isDepositOnly();
        $allowCancellation = ClinicSettings::allowPatientCancellation();

        $models = Payment::query()
            ->whereHas('appointment', static function (Builder $q) use ($patientId): void {
                $q->where('patient_id', $patientId);
            })
            ->with([
                'refunds' => static fn ($q) => $q->orderByDesc('id'),
                'appointment' => static function ($q): void {
                    $q->with(['service' => static fn ($sq) => $sq->withTrashed()]);
                },
            ])
            ->orderByDesc('id')
            ->limit(100)
            ->get();

        $payments = $models->map(function (Payment $payment) use ($showPrices): object {
            $appointment = $payment->appointment;
            $statusValue = $payment->status instanceof \BackedEnum ? (string) $payment->status->value : (string) $payment->status;
            $method = (string) ($payment->payment_method ?? 'gateway');
            $isOnline = $method === 'gateway';
            $latestRefund = $payment->refunds->first();

            $refund = null;

            if ($latestRefund !== null) {
                $refund = (object) [
                    'amount_label' => Money::tomanLabel($latestRefund->amount),
                    'status' => $latestRefund->status,
                    'reason' => $latestRefund->reason,
                    'processed_at_label' => $latestRefund->processed_at !== null
                        ? JalaliDate::label($latestRefund->processed_at, 'j F Y')
                        : null,
                ];
            }

            $discountAmount = (float) ($appointment->discount_amount ?? 0.0);

            $action = null;
            $idempotencyKey = null;

            if ($statusValue === PaymentStatus::PENDING->value && $isOnline && $appointment !== null) {
                $appointmentStatus = $appointment->status instanceof \BackedEnum
                    ? (string) $appointment->status->value
                    : (string) $appointment->status;

                $holdExpired = $appointment->hold_expires_at !== null && $appointment->hold_expires_at->isPast();

                if ($appointmentStatus === AppointmentStatus::PENDING->value && ! $holdExpired) {
                    $action = 'continue_payment';
                    // Stable per rendered page: a double-click / browser re-submit
                    // of the same form maps to the same PaymentAttempt row.
                    $idempotencyKey = 'pay-' . $payment->id . '-' . Str::uuid();
                }
            }

            return (object) [
                'id' => $payment->id,
                'date_label' => JalaliDate::label($payment->paid_at ?? $payment->created_at, 'j F Y'),
                'service_name' => $appointment?->service?->name ?? 'خدمت تصویربرداری',
                'booking_code' => $appointment?->booking_code ?? '—',
                'method' => $isOnline ? 'online' : 'pos',
                'method_label' => $this->methodLabel($method),
                'amount_label' => Money::tomanLabel($payment->amount),
                'discount_label' => ($showPrices && $discountAmount > 0) ? Money::tomanLabel($discountAmount) : null,
                'discount_source_label' => ($showPrices && $appointment?->discount_source === 'online_booking' && $discountAmount > 0)
                    ? (Money::toPersianDigits((int) round((float) ($appointment->discount_percent ?? 0))) . '٪ رزرو آنلاین')
                    : null,
                'status' => $payment->status,
                'refund' => $refund,
                'action' => $action,
                'idempotency_key' => $idempotencyKey,
            ];
        })->values();

        $successfulStatuses = [
            PaymentStatus::PAID->value,
            PaymentStatus::PARTIALLY_REFUNDED->value,
            PaymentStatus::REFUNDED->value,
        ];

        $paidTotalRial = $models
            ->filter(function (Payment $payment) use ($successfulStatuses): bool {
                $status = $payment->status instanceof \BackedEnum ? (string) $payment->status->value : (string) $payment->status;

                return in_array($status, $successfulStatuses, true) && $payment->paid_at !== null;
            })
            ->sum(static fn (Payment $payment): float => (float) $payment->amount);

        $discountTotalRial = $showPrices
            ? $models
                ->filter(function (Payment $payment) use ($successfulStatuses): bool {
                    $status = $payment->status instanceof \BackedEnum ? (string) $payment->status->value : (string) $payment->status;

                    return in_array($status, $successfulStatuses, true);
                })
                ->sum(static fn (Payment $payment): float => (float) ($payment->appointment->discount_amount ?? 0.0))
            : 0.0;

        $refundCount = $models->filter(static fn (Payment $payment): bool => $payment->refunds->isNotEmpty())->count();

        $summary = [
            'paid_total_label' => Money::tomanLabel($paidTotalRial),
            'discount_total_label' => Money::tomanLabel($discountTotalRial),
            'refund_count' => $refundCount,
        ];

        return view('patient.payments.index', [
            'payments' => $payments,
            'summary' => $summary,
            'showPrices' => $showPrices,
            'depositOnly' => $depositOnly,
            'allowCancellation' => $allowCancellation,
        ]);
    }

    /**
     * POST /panel/payments/{payment}/pay — starts (or continues) the gateway payment.
     *
     * Changed from GET to POST (CSRF-protected form) so a payment gateway
     * hand-off can never be triggered by a prefetched link, crawler or <img> tag.
     */
    public function pay(Request $request, int $payment): RedirectResponse
    {
        $patientId = (int) Auth::guard('patient')->id();

        $validated = $request->validate([
            'idempotency_key' => ['nullable', 'string', 'max:120'],
        ]);

        $idempotencyKey = isset($validated['idempotency_key']) ? trim((string) $validated['idempotency_key']) : null;

        if ($idempotencyKey === '') {
            $idempotencyKey = null;
        }

        $model = Payment::query()
            ->whereKey($payment)
            ->whereHas('appointment', static function (Builder $q) use ($patientId): void {
                $q->where('patient_id', $patientId);
            })
            ->with(['appointment.service' => static fn ($q) => $q->withTrashed()])
            ->first();

        if ($model === null) {
            abort(404);
        }

        $statusValue = $this->statusValue($model->status);

        if ($statusValue === PaymentStatus::PAID->value) {
            return redirect()->route('patient.payments.index')
                ->with('info', 'این پرداخت قبلاً با موفقیت انجام شده است.');
        }

        if ($statusValue !== PaymentStatus::PENDING->value) {
            return redirect()->route('patient.payments.index')
                ->with('error', 'این پرداخت قابل ادامه نیست؛ لطفاً دوباره نوبت رزرو کنید.');
        }

        $appointment = $model->appointment;

        if ($appointment === null) {
            return redirect()->route('patient.payments.index')->with('error', 'نوبت مرتبط با این پرداخت پیدا نشد.');
        }

        $appointmentStatus = $this->statusValue($appointment->status);

        if ($appointmentStatus !== AppointmentStatus::PENDING->value) {
            return redirect()->route('patient.payments.index')
                ->with('error', 'این نوبت در انتظار پرداخت نیست؛ ادامه پرداخت ممکن نیست.');
        }

        if ($appointment->hold_expires_at !== null && $appointment->hold_expires_at->isPast()) {
            $this->releaseExpiredHold($appointment->id);

            return redirect()->route('patient.appointments.create')
                ->with('error', 'مهلت نگه‌داشتن این زمان به پایان رسید؛ لطفاً زمان دیگری انتخاب کنید.');
        }

        if ($this->gateway->isSandbox() && ! Route::has('patient.payments.sandbox')) {
            return redirect()->route('patient.payments.index')
                ->with('error', 'صفحه شبیه‌ساز درگاه فعال نیست؛ PAYMENT_SANDBOX را بررسی کنید.');
        }

        // Step 1: SHORT transaction — lock Payment, re-check state, and either
        // reuse an active PaymentAttempt or commit a fresh `initiating` row.
        // The gateway HTTP call NEVER happens in here.
        $prepared = DB::transaction(function () use ($model, $appointment, $idempotencyKey): array {
            $this->locks->lockResources(
                $appointment->patient_id !== null ? (int) $appointment->patient_id : null,
                $appointment->service_id !== null ? (int) $appointment->service_id : null,
                $appointment->device_id !== null ? (int) $appointment->device_id : null,
                $appointment->doctor_profile_id !== null ? (int) $appointment->doctor_profile_id : null,
            );

            $lockedAppointment = Appointment::query()->whereKey($appointment->id)->lockForUpdate()->first();
            $lockedPayment = Payment::query()->whereKey($model->id)->lockForUpdate()->first();

            if ($lockedPayment === null || $lockedAppointment === null) {
                return ['outcome' => 'error', 'message' => 'پرداخت یا نوبت مرتبط پیدا نشد.'];
            }

            $lockedStatus = $this->statusValue($lockedPayment->status);

            if ($lockedStatus === PaymentStatus::PAID->value) {
                return ['outcome' => 'paid'];
            }

            if ($lockedStatus !== PaymentStatus::PENDING->value) {
                return ['outcome' => 'error', 'message' => 'این پرداخت قابل ادامه نیست؛ لطفاً دوباره نوبت رزرو کنید.'];
            }

            if ($this->statusValue($lockedAppointment->status) !== AppointmentStatus::PENDING->value) {
                return ['outcome' => 'error', 'message' => 'این نوبت در انتظار پرداخت نیست؛ ادامه پرداخت ممکن نیست.'];
            }

            $now = now();

            if ($lockedAppointment->hold_expires_at !== null && $lockedAppointment->hold_expires_at->isPast()) {
                return ['outcome' => 'expired'];
            }

            $expiresAt = $lockedAppointment->hold_expires_at !== null && $lockedAppointment->hold_expires_at->isFuture()
                ? $lockedAppointment->hold_expires_at->copy()
                : $now->copy()->addMinutes(15);

            $amountRial = (int) round((float) $lockedPayment->amount);
            $gatewayName = $this->gateway->gatewayName();

            $byKey = null;

            if ($idempotencyKey !== null) {
                $byKey = PaymentAttempt::query()
                    ->where('idempotency_key', $idempotencyKey)
                    ->lockForUpdate()
                    ->first();

                if ($byKey !== null && (int) $byKey->payment_id !== (int) $lockedPayment->id) {
                    return ['outcome' => 'error', 'message' => 'کلید یکتاسازی درخواست معتبر نیست؛ صفحه را دوباره باز کنید.'];
                }
            }

            // Same form re-submitted: reuse the attempt created by the first submit.
            if ($byKey !== null && $byKey->isActive()) {
                if ($byKey->statusValue() === PaymentAttempt::STATUS_PENDING && trim((string) $byKey->authority) !== '') {
                    return ['outcome' => 'reuse', 'attempt_id' => (int) $byKey->id];
                }

                if (
                    $byKey->statusValue() === PaymentAttempt::STATUS_INITIATING
                    && $byKey->created_at !== null
                    && $byKey->created_at->gt($now->copy()->subSeconds(30))
                ) {
                    return ['outcome' => 'in_progress'];
                }
            }

            // Any active pending attempt for this payment (different token/new tab):
            // reuse it instead of creating a second authority at the gateway.
            $active = PaymentAttempt::query()
                ->where('payment_id', $lockedPayment->id)
                ->where('status', PaymentAttempt::STATUS_PENDING)
                ->whereNotNull('authority')
                ->where('authority', '<>', '')
                ->where(function ($q) use ($now): void {
                    $q->whereNull('expires_at')->orWhere('expires_at', '>', $now);
                })
                ->orderByDesc('id')
                ->lockForUpdate()
                ->first();

            if ($active !== null) {
                return ['outcome' => 'reuse', 'attempt_id' => (int) $active->id];
            }

            // Housekeeping: mark stale `initiating` attempts (crashed workers) expired.
            PaymentAttempt::query()
                ->where('payment_id', $lockedPayment->id)
                ->where('status', PaymentAttempt::STATUS_INITIATING)
                ->where(function ($q) use ($now): void {
                    $q->whereNull('created_at')->orWhere('created_at', '<=', $now->copy()->subSeconds(30));
                })
                ->update([
                    'status' => PaymentAttempt::STATUS_EXPIRED,
                    'updated_at' => $now,
                ]);

            // Re-submitted token whose attempt already ended: restart that same row.
            if ($byKey !== null) {
                $byKey->gateway = $gatewayName;
                $byKey->authority = null;
                $byKey->amount = $amountRial;
                $byKey->status = PaymentAttempt::STATUS_INITIATING;
                $byKey->expires_at = $expiresAt;
                $byKey->gateway_response = null;
                $byKey->save();

                return ['outcome' => 'created', 'attempt_id' => (int) $byKey->id];
            }

            $attempt = PaymentAttempt::query()->create([
                'payment_id' => (int) $lockedPayment->id,
                'idempotency_key' => $idempotencyKey ?? ('pay:' . $lockedPayment->id . ':' . Str::uuid()),
                'gateway' => $gatewayName,
                'authority' => null,
                'amount' => $amountRial,
                'status' => PaymentAttempt::STATUS_INITIATING,
                'expires_at' => $expiresAt,
                'gateway_response' => null,
            ]);

            return ['outcome' => 'created', 'attempt_id' => (int) $attempt->id];
        });

        if ($prepared['outcome'] === 'paid') {
            return redirect()->route('patient.payments.index')
                ->with('info', 'این پرداخت قبلاً با موفقیت انجام شده است.');
        }

        if ($prepared['outcome'] === 'error') {
            return redirect()->route('patient.payments.index')
                ->with('error', (string) $prepared['message']);
        }

        if ($prepared['outcome'] === 'in_progress') {
            return redirect()->route('patient.payments.index')
                ->with('info', 'اتصال به درگاه پرداخت در حال انجام است؛ لطفاً چند لحظه صبر کنید و دوباره تلاش کنید.');
        }

        if ($prepared['outcome'] === 'expired') {
            $this->releaseExpiredHold($appointment->id);

            return redirect()->route('patient.appointments.create')
                ->with('error', 'مهلت نگه‌داشتن این زمان به پایان رسید؛ لطفاً زمان دیگری انتخاب کنید.');
        }

        $attempt = PaymentAttempt::query()->find((int) $prepared['attempt_id']);

        if ($attempt === null) {
            return redirect()->route('patient.payments.index')
                ->with('error', 'ثبت تراکنش پرداخت ممکن نشد؛ لطفاً دوباره تلاش کنید.');
        }

        // Reused active attempt: redirect straight back to the bank without a new request.
        if ($prepared['outcome'] === 'reuse') {
            $authority = trim((string) $attempt->authority);

            if ($authority === '' || ! $attempt->isActive()) {
                return redirect()->route('patient.payments.index')
                    ->with('error', 'تراکنش قبلی منقضی شده است؛ لطفاً دوباره تلاش کنید.');
            }

            return redirect()->away($this->gateway->startPayUrl($model, $authority));
        }

        // Step 2: gateway HTTP call OUTSIDE any transaction.
        $callbackUrl = route('patient.payments.callback');
        $result = $this->gateway->request($model, $callbackUrl);

        if (! $result['ok'] || empty($result['authority']) || empty($result['redirect_url'])) {
            $this->failAttempt(
                (int) $attempt->id,
                (int) $model->id,
                (string) ($result['error_code'] ?? 'request_failed'),
                $result['raw'] ?? [],
                (string) ($result['correlation_id'] ?? ''),
            );

            return redirect()->route('patient.payments.index')
                ->with('error', $result['error'] ?: 'اتصال به درگاه پرداخت امکان‌پذیر نشد؛ لطفاً دوباره تلاش کنید.');
        }

        $authority = (string) $result['authority'];
        $requestRaw = $this->gateway->sanitizeResponse(
            is_array($result['raw'] ?? null) ? $result['raw'] : [],
            ['authority' => $authority, 'status' => 'request_ok']
        );
        $correlationId = mb_substr((string) ($result['correlation_id'] ?? ''), 0, 64);

        // Step 3: SHORT transaction — save authority on BOTH attempt + payment.
        $saved = DB::transaction(function () use ($attempt, $model, $authority, $requestRaw, $correlationId): bool {
            $lockedPayment = Payment::query()->whereKey($model->id)->lockForUpdate()->first();
            $lockedAttempt = PaymentAttempt::query()->whereKey($attempt->id)->lockForUpdate()->first();

            if ($lockedPayment === null || $lockedAttempt === null) {
                return false;
            }

            $authorityToSave = $authority;

            // Another concurrent submit already stored an authority on this attempt:
            // keep the first authority instead of overwriting it.
            if (trim((string) $lockedAttempt->authority) !== '' && (string) $lockedAttempt->authority !== $authorityToSave) {
                $authorityToSave = (string) $lockedAttempt->authority;
            }

            $authorityConflict = Payment::query()
                ->where('authority', $authorityToSave)
                ->whereKeyNot($lockedPayment->id)
                ->exists()
                || PaymentAttempt::query()
                    ->where('authority', $authorityToSave)
                    ->whereKeyNot($lockedAttempt->id)
                    ->exists();

            if ($authorityConflict) {
                return false;
            }

            $lockedAttempt->authority = $authorityToSave;
            $lockedAttempt->gateway = $this->gateway->gatewayName();
            $lockedAttempt->status = PaymentAttempt::STATUS_PENDING;
            $attemptResponse = is_array($lockedAttempt->gateway_response) ? $lockedAttempt->gateway_response : [];
            $attemptResponse['request'] = $requestRaw;

            if ($correlationId !== '') {
                $attemptResponse['request_correlation_id'] = $correlationId;
            }

            $lockedAttempt->gateway_response = $attemptResponse;
            $lockedAttempt->save();

            $lockedPayment->authority = $authorityToSave;
            $lockedPayment->gateway = $this->gateway->gatewayName();
            $paymentResponse = is_array($lockedPayment->gateway_response) ? $lockedPayment->gateway_response : [];
            $paymentResponse['request'] = $requestRaw;

            if ($correlationId !== '') {
                $paymentResponse['request_correlation_id'] = $correlationId;
            }

            $lockedPayment->gateway_response = $paymentResponse;
            $lockedPayment->save();

            return true;
        });

        if (! $saved) {
            $this->failAttempt((int) $attempt->id, (int) $model->id, 'authority_conflict', [], $correlationId);

            return redirect()->route('patient.payments.index')
                ->with('error', 'ثبت تراکنش درگاه ممکن نشد؛ لطفاً دوباره تلاش کنید.');
        }

        return redirect()->away((string) $result['redirect_url']);
    }

    /**
     * Mark an attempt failed after a gateway request error (short transaction).
     *
     * @param  array<string, mixed>  $raw
     */
    private function failAttempt(int $attemptId, int $paymentId, string $errorCode, array $raw, string $correlationId): void
    {
        DB::transaction(function () use ($attemptId, $paymentId, $errorCode, $raw, $correlationId): void {
            $lockedPayment = Payment::query()->whereKey($paymentId)->lockForUpdate()->first();
            $lockedAttempt = PaymentAttempt::query()->whereKey($attemptId)->lockForUpdate()->first();

            if ($lockedAttempt === null) {
                return;
            }

            $safeRaw = $this->gateway->sanitizeResponse($raw, ['status' => 'request_failed']);
            $response = is_array($lockedAttempt->gateway_response) ? $lockedAttempt->gateway_response : [];
            $response['request'] = $safeRaw;
            $response['request_error'] = mb_substr($errorCode, 0, 100);

            if ($correlationId !== '') {
                $response['request_correlation_id'] = $correlationId;
            }

            $lockedAttempt->gateway_response = $response;
            $lockedAttempt->status = PaymentAttempt::STATUS_FAILED;
            $lockedAttempt->save();

            if ($lockedPayment !== null && trim((string) $lockedPayment->authority) === '') {
                $paymentResponse = is_array($lockedPayment->gateway_response) ? $lockedPayment->gateway_response : [];
                $paymentResponse['request'] = $safeRaw;
                $paymentResponse['request_error'] = mb_substr($errorCode, 0, 100);
                $lockedPayment->gateway_response = $paymentResponse;
                $lockedPayment->save();
            }
        });
    }

    private function releaseExpiredHold(int $appointmentId): void
    {
        DB::transaction(function () use ($appointmentId): void {
            $appointment = Appointment::query()->whereKey($appointmentId)->first();

            if ($appointment === null) {
                return;
            }

            // Single source of truth for cancellation: canonical lock order
            // (patient -> service -> device -> doctor -> appointment), cancels
            // pending payments, frees discount quota and writes history + audit.
            $this->cancellations->cancel($appointment, [
                'staff_user_id' => null,
                'reason' => 'hold_expired',
                'note' => 'مهلت پرداخت منقضی شد',
                'allowed_from' => [AppointmentStatus::PENDING->value],
                'audit_action' => 'appointment.hold_expired',
                'patient_id' => (int) $appointment->patient_id,
                'ip_address' => request()->ip(),
                'user_agent' => mb_substr((string) request()->userAgent(), 0, 500),
            ]);
        });
    }

    private function statusValue(mixed $status): string
    {
        return $status instanceof \BackedEnum ? (string) $status->value : (string) $status;
    }

    private function methodLabel(string $method): string
    {
        return match ($method) {
            'gateway' => 'آنلاین — درگاه ' . ($this->gateway->gatewayName() === 'zarinpal' ? 'زرین‌پال' : $this->gateway->gatewayName()),
            'pos' => 'حضوری — کارتخوان (POS)',
            'cash' => 'حضوری — نقدی',
            'card_to_card' => 'حضوری — کارت به کارت',
            default => 'سایر',
        };
    }
}
