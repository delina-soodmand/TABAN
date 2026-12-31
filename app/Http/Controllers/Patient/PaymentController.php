<?php

namespace App\Http\Controllers\Patient;

use App\Enums\AppointmentStatus;
use App\Enums\PaymentStatus;
use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\AppointmentStatusHistory;
use App\Models\DiscountRedemption;
use App\Models\Payment;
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
 * Patient payments list + "pay / continue payment" gateway hand-off.
 *
 * View contract (resources/views/patient/payments/index.blade.php):
 *   $payments, $summary
 *
 * Amounts are read from payments.amount (server-side snapshot) — never from
 * the request. Each payment belongs to an appointment of the logged-in
 * patient; anything else returns 404.
 */
class PaymentController extends Controller
{
    public function __construct(private readonly PaymentGatewayManager $gateway)
    {
    }

    public function index(Request $request): View
    {
        $patientId = (int) Auth::guard('patient')->id();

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

        $payments = $models->map(function (Payment $payment): object {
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

            if ($statusValue === PaymentStatus::PENDING->value && $isOnline && $appointment !== null) {
                $appointmentStatus = $appointment->status instanceof \BackedEnum
                    ? (string) $appointment->status->value
                    : (string) $appointment->status;

                $holdExpired = $appointment->hold_expires_at !== null && $appointment->hold_expires_at->isPast();

                if ($appointmentStatus === AppointmentStatus::PENDING->value && ! $holdExpired) {
                    $action = 'continue_payment';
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
                'discount_label' => $discountAmount > 0 ? Money::tomanLabel($discountAmount) : null,
                'discount_source_label' => ($appointment?->discount_source === 'online_booking' && $discountAmount > 0)
                    ? (Money::toPersianDigits((int) round((float) ($appointment->discount_percent ?? 0))) . '٪ رزرو آنلاین')
                    : null,
                'status' => $payment->status,
                'refund' => $refund,
                'action' => $action,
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

        $discountTotalRial = $models
            ->filter(function (Payment $payment) use ($successfulStatuses): bool {
                $status = $payment->status instanceof \BackedEnum ? (string) $payment->status->value : (string) $payment->status;

                return in_array($status, $successfulStatuses, true);
            })
            ->sum(static fn (Payment $payment): float => (float) ($payment->appointment->discount_amount ?? 0.0));

        $refundCount = $models->filter(static fn (Payment $payment): bool => $payment->refunds->isNotEmpty())->count();

        $summary = [
            'paid_total_label' => Money::tomanLabel($paidTotalRial),
            'discount_total_label' => Money::tomanLabel($discountTotalRial),
            'refund_count' => $refundCount,
        ];

        return view('patient.payments.index', [
            'payments' => $payments,
            'summary' => $summary,
        ]);
    }

    /**
     * GET /panel/payments/{payment}/pay — starts (or continues) the gateway payment.
     */
    public function pay(Request $request, int $payment): RedirectResponse
    {
        $patientId = (int) Auth::guard('patient')->id();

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

        $statusValue = $model->status instanceof \BackedEnum ? (string) $model->status->value : (string) $model->status;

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

        $appointmentStatus = $appointment->status instanceof \BackedEnum
            ? (string) $appointment->status->value
            : (string) $appointment->status;

        if ($appointmentStatus !== AppointmentStatus::PENDING->value) {
            return redirect()->route('patient.payments.index')
                ->with('error', 'این نوبت در انتظار پرداخت نیست؛ ادامه پرداخت ممکن نیست.');
        }

        if ($appointment->hold_expires_at !== null && $appointment->hold_expires_at->isPast()) {
            $this->releaseExpiredHold($appointment->id);

            return redirect()->route('patient.appointments.create')
                ->with('error', 'مهلت نگه‌داشتن این زمان به پایان رسید؛ لطفاً زمان دیگری انتخاب کنید.');
        }

        if ($this->gateway->isSandbox() && ! \Illuminate\Support\Facades\Route::has('patient.payments.sandbox')) {
            return redirect()->route('patient.payments.index')
                ->with('error', 'صفحه شبیه‌ساز درگاه فعال نیست؛ PAYMENT_SANDBOX را بررسی کنید.');
        }

        $callbackUrl = route('patient.payments.callback');
        $result = $this->gateway->request($model, $callbackUrl);

        if (! $result['ok'] || $result['authority'] === null || $result['redirect_url'] === null) {
            return redirect()->route('patient.payments.index')
                ->with('error', $result['error'] ?: 'اتصال به درگاه پرداخت امکان‌پذیر نشد؛ لطفاً دوباره تلاش کنید.');
        }

        $model->authority = $result['authority'];
        $model->gateway = $this->gateway->gatewayName();
        $response = is_array($model->gateway_response) ? $model->gateway_response : [];
        $response['request'] = $result['raw'];
        $model->gateway_response = $response;
        $model->save();

        return redirect()->away((string) $result['redirect_url']);
    }

    private function releaseExpiredHold(int $appointmentId): void
    {
        DB::transaction(function () use ($appointmentId): void {
            $locked = Appointment::query()->whereKey($appointmentId)->lockForUpdate()->first();

            if ($locked === null) {
                return;
            }

            $status = $locked->status instanceof \BackedEnum ? (string) $locked->status->value : (string) $locked->status;

            if ($status !== AppointmentStatus::PENDING->value) {
                return;
            }

            $locked->status = AppointmentStatus::CANCELLED;
            $locked->cancelled_at = now();
            $locked->cancellation_reason = 'hold_expired';
            $locked->hold_expires_at = null;
            $locked->save();

            AppointmentStatusHistory::query()->create([
                'appointment_id' => $locked->id,
                'old_status' => AppointmentStatus::PENDING->value,
                'new_status' => AppointmentStatus::CANCELLED->value,
                'changed_by_staff_user_id' => null,
                'note' => 'مهلت پرداخت منقضی شد',
            ]);

            Payment::query()
                ->where('appointment_id', $locked->id)
                ->where('status', PaymentStatus::PENDING->value)
                ->update(['status' => PaymentStatus::CANCELLED->value]);

            DiscountRedemption::query()->where('appointment_id', $locked->id)->delete();
        });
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
