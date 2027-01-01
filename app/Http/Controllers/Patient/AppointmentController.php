<?php

namespace App\Http\Controllers\Patient;

use App\Enums\PaymentStatus;
use App\Enums\RefundStatus;
use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\CancellationPolicy;
use App\Models\Payment;
use App\Models\Refund;
use App\Services\Booking\AppointmentCancellationService;
use App\Services\Booking\AppointmentPresenter;
use App\Services\Booking\BookingLockHelper;
use App\Support\ClinicSettings;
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
    public function __construct(
        private readonly AppointmentPresenter $presenter,
        private readonly AppointmentCancellationService $cancellations,
        private readonly BookingLockHelper $locks,
    ) {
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

        $allowCancellation = ClinicSettings::allowPatientCancellation();
        $showPrices = ClinicSettings::showServicePrices();
        $depositOnly = ClinicSettings::isDepositOnly();

        $cancellationPolicy = $allowCancellation
            ? ('لغو نوبت تا ' . Money::toPersianDigits($hours)
                . ' ساعت قبل از زمان نوبت رایگان است و در صورت پرداخت آنلاین، کل مبلغ به حساب شما بازمی‌گردد. پس از پایان این مهلت، لغو نوبت مشمول کسر هزینه طبق قوانین کلینیک است.')
            : ('لغو نوبت و استرداد وجه به‌صورت آنلاین فعال نیست؛ برای هماهنگی یا لغو نوبت با پذیرش کلینیک به شماره '
                . ClinicSettings::clinicPhonePersian() . ' تماس بگیرید.');

        return view('patient.appointments.index', [
            'upcomingAppointments' => $upcomingAppointments,
            'pastAppointments' => $pastAppointments,
            'cancellationPolicy' => $cancellationPolicy,
            'upcomingCount' => $upcomingAppointments->count(),
            'allowCancellation' => $allowCancellation,
            'showPrices' => $showPrices,
            'depositOnly' => $depositOnly,
        ]);
    }

    /**
     * DELETE /panel/appointments/{appointment}
     */
    public function cancel(Request $request, int $appointment): RedirectResponse
    {
        // Real clinic rule: patients cannot cancel appointments or request a
        // refund online. Reception handles cancellations by phone.
        if (! ClinicSettings::allowPatientCancellation()) {
            return redirect()->route('patient.appointments.index')
                ->with('error', 'لغو نوبت و استرداد وجه به‌صورت آنلاین فعال نیست؛ لطفاً با پذیرش کلینیک تماس بگیرید.');
        }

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
            $preview = Appointment::query()
                ->where('patient_id', $patientId)
                ->whereKey($appointment)
                ->first();

            if ($preview === null) {
                return ['status' => 'not_found'];
            }

            // Canonical lock order shared by EVERY booking/reschedule/cancel flow:
            // patient -> service -> device -> doctor -> appointment.
            $model = $this->locks->lockForAppointment($preview);

            if ($model === null || (int) $model->patient_id !== $patientId) {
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

            // Refund plan for paid ONLINE (gateway) payments, per cancellation policy.
            // Rows are created only after the cancellation itself succeeds.
            $refundPlan = [];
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
                $refundReason = 'لغو نوبت توسط بیمار — استرداد طبق قانون لغو';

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
                        $refundPlan[] = [
                            'payment_id' => $payment->id,
                            'amount' => $refundAmount,
                            'reason' => $refundReason,
                        ];
                        $refundTotal += $refundAmount;
                    }
                }
            }

            // Single transactional source of truth: locks, guards, status update,
            // pending payments -> cancelled, discount quota cleanup, history + audit.
            $cancelOutcome = $this->cancellations->cancel($model, [
                'staff_user_id' => null,
                'reason' => $reasonText,
                'note' => $reasonText,
                'allowed_from' => ['pending', 'awaiting_call', 'confirmed'],
                'audit_action' => 'patient.appointment_cancelled',
                'audit_old_values' => ['status' => $oldStatus, 'hold_expires_at' => null],
                'audit_new_values' => [
                    'refund_pending_rial' => $refundTotal,
                ],
                'patient_id' => $patientId,
                'ip_address' => request()->ip(),
                'user_agent' => mb_substr((string) request()->userAgent(), 0, 500),
            ]);

            if (! ($cancelOutcome['cancelled'] ?? false)) {
                return [
                    'status' => 'blocked',
                    'message' => (string) ($cancelOutcome['message'] ?? 'امکان لغو این نوبت وجود ندارد.'),
                ];
            }

            foreach ($refundPlan as $row) {
                Refund::query()->create([
                    'payment_id' => $row['payment_id'],
                    'amount' => $row['amount'],
                    'status' => RefundStatus::PENDING->value,
                    'reason' => $row['reason'],
                ]);
            }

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
