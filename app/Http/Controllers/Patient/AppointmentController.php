<?php

namespace App\Http\Controllers\Patient;

use App\Enums\AppointmentStatus;
use App\Enums\PaymentStatus;
use App\Enums\RefundStatus;
use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\AppointmentStatusHistory;
use App\Models\AuditLog;
use App\Models\CancellationPolicy;
use App\Models\DiscountRedemption;
use App\Models\Payment;
use App\Models\Refund;
use App\Services\Booking\AppointmentPresenter;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Patient's own appointments: list (upcoming / past) and cancellation.
 *
 * Every query is scoped with where('patient_id', auth('patient')->id()) and
 * a missing/non-owned appointment returns 404 (never 403) so the existence of
 * other patients' records is never leaked.
 */
class AppointmentController extends Controller
{
    public function __construct(private readonly AppointmentPresenter $presenter)
    {
    }

    public function index(Request $request): View
    {
        $patientId = (int) Auth::guard('patient')->id();

        $base = Appointment::query()
            ->where('patient_id', $patientId)
            ->with([
                'service' => static fn ($q) => $q->withTrashed(),
                'clinic_branch',
                'doctor_profile.staff_user',
                'cancellation_policy',
            ])
            ->withCount(['medical_records as published_records_count' => function (Builder $q): void {
                $q->where('is_visible_to_patient', true)->whereNotNull('published_at');
            }]);

        $upcomingModels = (clone $base)
            ->whereIn('status', ['pending', 'awaiting_call', 'confirmed', 'checked_in', 'in_progress'])
            ->where('ends_at', '>=', now()->subMinutes(30))
            ->where(function (Builder $q): void {
                $q->where('status', '!=', 'pending')
                    ->orWhereNull('hold_expires_at')
                    ->orWhere('hold_expires_at', '>', now());
            })
            ->orderBy('starts_at')
            ->get();

        $pastModels = (clone $base)
            ->where(function (Builder $q): void {
                $q->whereNotIn('status', ['pending', 'awaiting_call', 'confirmed', 'checked_in', 'in_progress'])
                    ->orWhere('ends_at', '<', now()->subMinutes(30))
                    ->orWhere(function (Builder $expired): void {
                        $expired->where('status', 'pending')
                            ->whereNotNull('hold_expires_at')
                            ->where('hold_expires_at', '<=', now());
                    });
            })
            ->orderByDesc('starts_at')
            ->limit(30)
            ->get();

        $upcomingAppointments = $upcomingModels->map(fn (Appointment $appointment): object => $this->presenter->common($appointment))->values();
        $pastAppointments = $pastModels->map(fn (Appointment $appointment): object => $this->presenter->common($appointment))->values();

        $policy = CancellationPolicy::query()->where('is_active', true)->orderBy('id')->first();
        $hours = $policy !== null ? max(0, (int) $policy->free_cancellation_before_hours) : 24;

        $cancellationPolicy = 'لغو نوبت تا ' . Money::toPersianDigits($hours)
            . ' ساعت قبل از زمان نوبت رایگان است و در صورت پرداخت آنلاین، کل مبلغ به حساب شما بازمی‌گردد. پس از پایان این مهلت، لغو نوبت مشمول کسر هزینه طبق قوانین کلینیک است.';

        return view('patient.appointments.index', [
            'upcomingAppointments' => $upcomingAppointments,
            'pastAppointments' => $pastAppointments,
            'cancellationPolicy' => $cancellationPolicy,
            'upcomingCount' => $upcomingAppointments->count(),
        ]);
    }

    /**
     * DELETE /panel/appointments/{appointment}
     */
    public function cancel(Request $request, int $appointment): RedirectResponse
    {
        $patientId = (int) Auth::guard('patient')->id();

        $validated = $request->validate([
            'reason' => ['nullable', 'string', Rule::in(['schedule', 'medical', 'rebooked', 'other'])],
        ], [
            'reason.in' => 'دلیل لغو انتخاب‌شده معتبر نیست.',
        ]);

        $owned = Appointment::query()
            ->where('patient_id', $patientId)
            ->whereKey($appointment)
            ->exists();

        if (! $owned) {
            abort(404);
        }

        $reasonLabels = [
            'schedule' => 'زمان نوبت مناسب نبود',
            'medical' => 'مشکل پزشکی یا آمادگی اسکن',
            'rebooked' => 'نوبت دیگری گرفته شد',
            'other' => 'سایر',
        ];
        $reasonKey = (string) ($validated['reason'] ?? 'other');
        $reasonText = 'لغو توسط بیمار — ' . ($reasonLabels[$reasonKey] ?? 'سایر');

        $result = DB::transaction(function () use ($appointment, $patientId, $reasonText): array {
            $model = Appointment::query()
                ->where('patient_id', $patientId)
                ->whereKey($appointment)
                ->lockForUpdate()
                ->first();

            if ($model === null) {
                return ['status' => 'not_found'];
            }

            $model->load(['service' => static fn ($q) => $q->withTrashed(), 'cancellation_policy']);
            $oldStatus = $this->presenter->statusValue($model);

            if (! in_array($oldStatus, ['pending', 'awaiting_call', 'confirmed'], true)) {
                return ['status' => 'blocked', 'message' => 'این نوبت در وضعیت فعلی قابل لغو نیست.'];
            }

            if ($model->starts_at === null || $model->starts_at->isPast()) {
                return ['status' => 'blocked', 'message' => 'زمان این نوبت گذشته است و امکان لغو آنلاین وجود ندارد.'];
            }

            $deadlineHours = $this->presenter->cancellationDeadlineHours($model);

            if ($oldStatus === 'confirmed' && now()->gt($model->starts_at->copy()->subHours($deadlineHours))) {
                return [
                    'status' => 'blocked',
                    'message' => 'مهلت لغو نوبت (' . Money::toPersianDigits($deadlineHours)
                        . ' ساعت قبل از نوبت) گذشته است؛ لطفاً برای هماهنگی با پذیرش تابان تماس بگیرید.',
                ];
            }

            if ($oldStatus === 'pending' && $model->hold_expires_at !== null && $model->hold_expires_at->isPast()) {
                return ['status' => 'blocked', 'message' => 'مهلت نگه‌داشتن این نوبت به پایان رسیده است.'];
            }

            $model->status = AppointmentStatus::CANCELLED;
            $model->cancelled_at = now();
            $model->cancelled_by_staff_user_id = null;
            $model->cancellation_reason = mb_substr($reasonText, 0, 255);
            $model->hold_expires_at = null;
            $model->save();

            AppointmentStatusHistory::query()->create([
                'appointment_id' => $model->id,
                'old_status' => $oldStatus,
                'new_status' => AppointmentStatus::CANCELLED->value,
                'changed_by_staff_user_id' => null,
                'note' => $reasonText,
            ]);

            // Any unpaid payment for this appointment can no longer be completed.
            $cancelledPending = Payment::query()
                ->where('appointment_id', $model->id)
                ->where('status', PaymentStatus::PENDING->value)
                ->update(['status' => PaymentStatus::CANCELLED->value]);

            // Free the usage-limit slot of any recorded online discount.
            DiscountRedemption::query()->where('appointment_id', $model->id)->delete();

            // Refund for paid ONLINE (gateway) payments, per cancellation policy.
            $refundTotal = 0.0;
            $paidPayments = Payment::query()
                ->where('appointment_id', $model->id)
                ->where('status', PaymentStatus::PAID->value)
                ->where('payment_method', 'gateway')
                ->get();

            if ($paidPayments->isNotEmpty()) {
                $policy = $model->cancellation_policy ?: CancellationPolicy::query()
                    ->where('is_active', true)
                    ->orderBy('id')
                    ->first();

                $freeHours = $policy !== null ? max(0, (int) $policy->free_cancellation_before_hours) : $deadlineHours;
                $eligible = now()->lte($model->starts_at->copy()->subHours($freeHours));

                foreach ($paidPayments as $payment) {
                    $alreadyReserved = (float) Refund::query()
                        ->where('payment_id', $payment->id)
                        ->whereIn('status', [RefundStatus::PENDING->value, RefundStatus::PROCESSED->value])
                        ->sum('amount');

                    $refundable = max(0.0, (float) $payment->amount - $alreadyReserved);

                    if ($refundable <= 0.0) {
                        continue;
                    }

                    $refundAmount = 0.0;

                    if ($eligible) {
                        $type = (string) ($policy->refund_type ?? 'full');
                        $value = (float) ($policy->refund_value ?? 0);

                        $refundAmount = match ($type) {
                            'full' => $refundable,
                            'percentage' => round($refundable * max(0.0, min(100.0, $value)) / 100),
                            'fixed' => min($refundable, max(0.0, $value)),
                            default => 0.0,
                        };
                    }

                    if ($refundAmount > 0.0) {
                        Refund::query()->create([
                            'payment_id' => $payment->id,
                            'amount' => $refundAmount,
                            'status' => RefundStatus::PENDING->value,
                            'reason' => 'لغو نوبت توسط بیمار — استرداد طبق قانون لغو',
                        ]);

                        $refundTotal += $refundAmount;
                    }
                }
            }

            AuditLog::query()->create([
                'staff_user_id' => null,
                'patient_id' => $patientId,
                'action' => 'patient.appointment_cancelled',
                'auditable_type' => Appointment::class,
                'auditable_id' => $model->id,
                'ip_address' => request()->ip(),
                'user_agent' => mb_substr((string) request()->userAgent(), 0, 500),
                'old_values' => ['status' => $oldStatus, 'hold_expires_at' => null],
                'new_values' => [
                    'status' => AppointmentStatus::CANCELLED->value,
                    'cancellation_reason' => $reasonText,
                    'refund_pending_rial' => $refundTotal,
                    'pending_payments_cancelled' => (int) $cancelledPending,
                ],
            ]);

            return ['status' => 'ok', 'refund' => $refundTotal];
        });

        if ($result['status'] === 'not_found') {
            abort(404);
        }

        if ($result['status'] === 'blocked') {
            return redirect()->route('patient.appointments.index')->with('error', (string) $result['message']);
        }

        $message = 'نوبت شما لغو شد.';

        if (($result['refund'] ?? 0.0) > 0.0) {
            $message .= ' مبلغ قابل استرداد (' . Money::tomanLabel($result['refund'])
                . ') ثبت شد و پس از تأیید پذیرش به حساب شما بازمی‌گردد.';
        }

        return redirect()->route('patient.appointments.index')->with('success', $message);
    }
}
