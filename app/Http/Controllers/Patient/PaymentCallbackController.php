<?php

namespace App\Http\Controllers\Patient;

use App\Enums\AppointmentStatus;
use App\Enums\PaymentStatus;
use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\AppointmentStatusHistory;
use App\Models\AuditLog;
use App\Models\DiscountRedemption;
use App\Models\Payment;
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
 * Callback rules:
 *  - the payment is found by `authority` AND must belong to the logged-in patient (else 404)
 *  - everything happens in DB::transaction with lockForUpdate
 *  - idempotent: a payment that is already `paid` is shown as success without changes
 *  - the amount is never read from the request; verified amount must equal payments.amount
 *  - success: payment paid, appointment confirmed (or awaiting_call if the service
 *    requires a phone call), hold_expires_at cleared, status history + audit log written
 *  - failure: payment failed, pending appointment cancelled (slot released)
 */
class PaymentCallbackController extends Controller
{
    public function __construct(
        private readonly PaymentGatewayManager $gateway,
        private readonly OnlineDiscountCalculator $discounts,
    ) {
    }

    public function handle(Request $request): View|RedirectResponse
    {
        $patientId = (int) Auth::guard('patient')->id();
        $authority = trim((string) $request->query('Authority', $request->input('Authority', '')));
        $status = strtoupper(trim((string) $request->query('Status', $request->input('Status', ''))));

        if ($authority === '') {
            return redirect()->route('patient.payments.index')->with('error', 'پاسخ درگاه پرداخت معتبر نیست.');
        }

        $payment = Payment::query()
            ->where('authority', $authority)
            ->whereHas('appointment', static function (Builder $q) use ($patientId): void {
                $q->where('patient_id', $patientId);
            })
            ->with([
                'appointment' => static function ($q): void {
                    $q->with(['service' => static fn ($sq) => $sq->withTrashed()]);
                },
            ])
            ->first();

        if ($payment === null) {
            abort(404);
        }

        $currentStatus = $payment->status instanceof \BackedEnum ? (string) $payment->status->value : (string) $payment->status;

        // Idempotent: already paid — show the success page again, change nothing.
        if ($currentStatus === PaymentStatus::PAID->value) {
            return $this->resultView('success', $payment, 'این پرداخت قبلاً با موفقیت انجام شده است.', true);
        }

        $outcome = DB::transaction(function () use ($payment, $status, $authority): array {
            $locked = Payment::query()->whereKey($payment->id)->lockForUpdate()->first();

            if ($locked === null) {
                return ['status' => 'failure', 'message' => 'پرداخت پیدا نشد.', 'already_paid' => false];
            }

            $lockedStatus = $locked->status instanceof \BackedEnum ? (string) $locked->status->value : (string) $locked->status;

            if ($lockedStatus === PaymentStatus::PAID->value) {
                return ['status' => 'success', 'message' => 'این پرداخت قبلاً با موفقیت انجام شده است.', 'already_paid' => true];
            }

            $appointment = Appointment::query()
                ->whereKey($locked->appointment_id)
                ->lockForUpdate()
                ->first();

            if ($appointment === null) {
                return ['status' => 'failure', 'message' => 'نوبت مرتبط با این پرداخت پیدا نشد.', 'already_paid' => false];
            }

            $appointment->loadMissing(['service' => static fn ($q) => $q->withTrashed()]);
            $appointmentStatus = $appointment->status instanceof \BackedEnum
                ? (string) $appointment->status->value
                : (string) $appointment->status;

            $response = is_array($locked->gateway_response) ? $locked->gateway_response : [];

            $verified = [
                'ok' => false,
                'ref_id' => null,
                'verified_amount' => null,
                'error' => 'status_not_ok',
                'raw' => [],
            ];

            if ($status === 'OK') {
                $verified = $this->gateway->verify($locked, [
                    'Authority' => $authority,
                    'Status' => $status,
                ]);

                // The verified amount must equal the server-side payment amount.
                if ($verified['ok'] && $verified['verified_amount'] !== null) {
                    if (abs((float) $verified['verified_amount'] - (float) $locked->amount) > 0.01) {
                        $verified['ok'] = false;
                        $verified['error'] = 'amount_mismatch';
                    }
                }
            }

            if (! $verified['ok']) {
                $response['verify'] = $verified['raw'];
                $response['verify_error'] = $verified['error'];
                $locked->status = PaymentStatus::FAILED;
                $locked->gateway_response = $response;
                $locked->save();

                if ($appointmentStatus === AppointmentStatus::PENDING->value) {
                    $appointment->status = AppointmentStatus::CANCELLED;
                    $appointment->cancelled_at = now();
                    $appointment->cancelled_by_staff_user_id = null;
                    $appointment->cancellation_reason = 'payment_failed';
                    $appointment->hold_expires_at = null;
                    $appointment->save();

                    AppointmentStatusHistory::query()->create([
                        'appointment_id' => $appointment->id,
                        'old_status' => AppointmentStatus::PENDING->value,
                        'new_status' => AppointmentStatus::CANCELLED->value,
                        'changed_by_staff_user_id' => null,
                        'note' => 'پرداخت آنلاین ناموفق بود یا توسط کاربر لغو شد',
                    ]);

                    DiscountRedemption::query()->where('appointment_id', $appointment->id)->delete();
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
                        'error' => $verified['error'],
                        'appointment_id' => $appointment->id,
                    ],
                ]);

                return [
                    'status' => 'failure',
                    'message' => 'پرداخت ناموفق بود یا از سوی شما لغو شد. مبلغی از حساب شما کسر نشده است.',
                    'already_paid' => false,
                ];
            }

            $response['verify'] = $verified['raw'];

            $locked->status = PaymentStatus::PAID;
            $locked->paid_at = now();
            $locked->ref_id = $verified['ref_id'];
            $locked->gateway_transaction_id = $verified['ref_id'];
            $locked->gateway_response = $response;
            $locked->save();

            $service = $appointment->service;
            $requiresPhoneCall = $service !== null && (bool) $service->requires_phone_call;

            if ($requiresPhoneCall) {
                $appointment->status = AppointmentStatus::AWAITING_CALL;
                $appointment->phone_call_completed = false;
                $appointment->hold_expires_at = null;
            } else {
                $appointment->status = AppointmentStatus::CONFIRMED;
                $appointment->confirmed_at = $appointment->confirmed_at ?? now();
                $appointment->hold_expires_at = null;
            }

            $appointment->save();

            $newStatus = $appointment->status instanceof \BackedEnum
                ? (string) $appointment->status->value
                : (string) $appointment->status;

            AppointmentStatusHistory::query()->create([
                'appointment_id' => $appointment->id,
                'old_status' => $appointmentStatus,
                'new_status' => $newStatus,
                'changed_by_staff_user_id' => null,
                'note' => 'پرداخت آنلاین با موفقیت تأیید شد (کد پیگیری: ' . (string) ($verified['ref_id'] ?? '—') . ')',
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
                    'ref_id' => $verified['ref_id'],
                    'amount' => (float) $locked->amount,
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
            return redirect()->route('patient.payments.index');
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

    private function resultView(string $status, Payment $payment, string $message, bool $alreadyPaid): View
    {
        $appointment = $payment->appointment;
        $isSuccess = $status === 'success';

        return view('patient.payments.result', [
            'result' => $isSuccess ? 'success' : 'failure',
            'message' => $message,
            'alreadyPaid' => $alreadyPaid,
            'paymentId' => $payment->id,
            'amountLabel' => Money::tomanLabel($payment->amount),
            'refId' => $payment->ref_id,
            'paidAtLabel' => $payment->paid_at !== null ? JalaliDate::label($payment->paid_at, 'l j F Y') . ' — ' . JalaliDate::time($payment->paid_at) : null,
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
