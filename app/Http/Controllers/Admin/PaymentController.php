<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\InteractsWithAdminPanel;
use App\Http\Controllers\Controller;
use App\Enums\PaymentStatus;
use App\Enums\RefundStatus;
use App\Models\Appointment;
use App\Models\ClinicSetting;
use App\Models\Payment;
use App\Models\Refund;
use App\Support\PersianDigits;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Throwable;

/**
 * Payments (in-person POS / cash / card-to-card records) and refunds.
 *
 * Money rules (verified against migrations + slice 1):
 *   - payments.amount and refunds.amount are stored in IRR (Rials).
 *   - The forms in this panel take Toman and the controller multiplies by 10
 *     before saving; all list/detail screens show Toman (Rials / 10).
 *   - payments.payment_method is one of: gateway, pos, cash, card_to_card, other
 *     (this panel records in-person: pos, cash, card_to_card).
 *   - payments.idempotency_key is unique; the form carries a one-time UUID so
 *     a double click or browser re-submit never records the payment twice.
 *   - refunds are created as "pending" and are later marked "processed" or
 *     "failed" by a staff member with refunds.manage; the parent payment status
 *     is recomputed (paid / partially_refunded / refunded) every time.
 */
class PaymentController extends Controller
{
    use InteractsWithAdminPanel;

    /** In-person methods that this panel can record. */
    private const IN_PERSON_METHODS = ['pos', 'cash', 'card_to_card'];

    /** Full allowlist of the payments.payment_method enum. */
    private const ALL_METHODS = ['gateway', 'pos', 'cash', 'card_to_card', 'other'];

    /** Full allowlist of the payments.type enum. */
    private const TYPES = ['deposit', 'settlement', 'full', 'other'];

    /** Full allowlist of the payments.status enum. */
    private const STATUSES = ['pending', 'paid', 'failed', 'cancelled', 'refunded', 'partially_refunded'];

    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));
        $status = trim((string) $request->query('status', ''));
        $method = trim((string) $request->query('payment_method', ''));

        if (! in_array($status, self::STATUSES, true)) {
            $status = '';
        }

        if (! in_array($method, self::ALL_METHODS, true)) {
            $method = '';
        }

        $dateFrom = $this->parseDate($request->query('date_from'));
        $dateTo = $this->parseDate($request->query('date_to'));

        $query = Payment::query()->with([
            'appointment' => static function ($q): void {
                $q->with([
                    'patient' => static fn ($pq) => $pq->withTrashed(),
                    'service' => static fn ($sq) => $sq->withTrashed(),
                ]);
            },
            'recorded_by_staff_user',
        ])->withCount('refunds');

        if ($status !== '') {
            $query->where('status', $status);
        }

        if ($method !== '') {
            $query->where('payment_method', $method);
        }

        if ($dateFrom !== null) {
            $query->whereRaw('DATE(COALESCE(paid_at, created_at)) >= ?', [$dateFrom->toDateString()]);
        }

        if ($dateTo !== null) {
            $query->whereRaw('DATE(COALESCE(paid_at, created_at)) <= ?', [$dateTo->toDateString()]);
        }

        if ($search !== '') {
            foreach ($this->searchTerms($search) as $term) {
                $like = '%' . $term . '%';

                $query->where(function (EloquentBuilder $q) use ($like): void {
                    $q->where('ref_id', 'like', $like)
                        ->orWhere('gateway_transaction_id', 'like', $like)
                        ->orWhere('authority', 'like', $like)
                        ->orWhereHas('appointment', function (EloquentBuilder $aq) use ($like): void {
                            $aq->where('booking_code', 'like', $like)
                                ->orWhereHas('patient', function (EloquentBuilder $pq) use ($like): void {
                                    $pq->withTrashed()->where(function (EloquentBuilder $p) use ($like): void {
                                        $p->where('first_name', 'like', $like)
                                            ->orWhere('last_name', 'like', $like)
                                            ->orWhere('phone', 'like', $like)
                                            ->orWhere('national_code', 'like', $like);
                                    });
                                });
                        });
                });
            }
        }

        $payments = $query
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        $todayDate = Carbon::today()->toDateString();
        $paidToday = Payment::query()
            ->where('status', PaymentStatus::PAID->value)
            ->whereDate('paid_at', $todayDate);

        $todayRevenueToman = (int) round(
            ((float) (clone $paidToday)->where('currency', 'IRR')->sum('amount')) / 10
            + (float) (clone $paidToday)->where('currency', '!=', 'IRR')->sum('amount')
        );

        $pendingRefunds = Refund::query()
            ->where('status', RefundStatus::PENDING->value)
            ->count();

        return view('admin.pages.payments.index', array_merge([
            'payments' => $payments,
            'search' => $search,
            'status' => $status,
            'method' => $method,
            'dateFrom' => $request->query('date_from'),
            'dateTo' => $request->query('date_to'),
            'statusLabels' => $this->statusLabels(),
            'methodLabels' => $this->methodLabels(),
            'typeLabels' => $this->typeLabels(),
            'todayRevenueToman' => $todayRevenueToman,
            'pendingRefunds' => $pendingRefunds,
        ], $this->adminLayoutData()));
    }

    public function create(Request $request): View
    {
        $appointment = null;
        $remainingToman = 0;

        $appointmentId = $this->positiveIntOrNull($request->query('appointment_id'));
        $bookingCode = trim(PersianDigits::toLatin((string) $request->query('booking_code', '')));

        if ($appointmentId !== null) {
            $appointment = Appointment::query()
                ->with([
                    'patient' => static fn ($q) => $q->withTrashed(),
                    'service' => static fn ($q) => $q->withTrashed(),
                ])
                ->find($appointmentId);
        } elseif ($bookingCode !== '') {
            $appointment = Appointment::query()
                ->with([
                    'patient' => static fn ($q) => $q->withTrashed(),
                    'service' => static fn ($q) => $q->withTrashed(),
                ])
                ->where('booking_code', $bookingCode)
                ->first();
        }

        if ($appointment !== null) {
            $remainingToman = $this->remainingToman($appointment);
        }

        return view('admin.pages.payments.create', array_merge([
            'appointment' => $appointment,
            'remainingToman' => $remainingToman,
            'bookingCode' => $bookingCode,
            'methodLabels' => $this->inPersonMethodLabels(),
            'typeLabels' => $this->typeLabels(),
            'idempotencyKey' => (string) Str::uuid(),
        ], $this->adminLayoutData()));
    }

    public function store(Request $request): RedirectResponse
    {
        $request->merge([
            'amount_toman' => PersianDigits::toLatin(trim((string) $request->input('amount_toman', ''))),
            'ref_id' => trim((string) $request->input('ref_id', '')) ?: null,
            'paid_at' => trim(PersianDigits::toLatin((string) $request->input('paid_at', ''))) ?: null,
        ]);

        $validated = $request->validate([
            'appointment_id' => ['required', 'integer', 'exists:appointments,id'],
            'amount_toman' => ['required', 'numeric', 'min:1', 'max:100000000000'],
            'payment_method' => ['required', 'string', Rule::in(self::IN_PERSON_METHODS)],
            'type' => ['required', 'string', Rule::in(self::TYPES)],
            'ref_id' => ['nullable', 'string', 'max:100'],
            'paid_at' => ['nullable', 'date'],
            'idempotency_key' => ['required', 'string', 'max:64', 'uuid'],
        ], [
            'appointment_id.required' => 'نوبت مربوط به پرداخت را انتخاب کنید.',
            'appointment_id.exists' => 'نوبت انتخاب‌شده پیدا نشد.',
            'amount_toman.required' => 'مبلغ پرداخت را به تومان وارد کنید.',
            'amount_toman.numeric' => 'مبلغ پرداخت باید عدد باشد.',
            'amount_toman.min' => 'مبلغ پرداخت باید حداقل ۱ تومان باشد.',
            'amount_toman.max' => 'مبلغ پرداخت بیش از حد مجاز است.',
            'payment_method.required' => 'روش پرداخت را انتخاب کنید.',
            'payment_method.in' => 'روش پرداخت باید یکی از POS، نقدی یا کارت‌به‌کارت باشد.',
            'type.required' => 'نوع پرداخت را انتخاب کنید.',
            'type.in' => 'نوع پرداخت انتخاب‌شده معتبر نیست.',
            'ref_id.max' => 'شماره پیگیری/مرجع حداکثر ۱۰۰ کاراکتر است.',
            'paid_at.date' => 'تاریخ پرداخت معتبر نیست.',
            'idempotency_key.required' => 'فیلد یکتاسازی درخواست ارسال نشده است؛ صفحه را دوباره باز کنید.',
            'idempotency_key.uuid' => 'فیلد یکتاسازی درخواست معتبر نیست؛ صفحه را دوباره باز کنید.',
        ]);

        $key = (string) $validated['idempotency_key'];

        // Idempotency: a re-submitted form returns the payment recorded the first time.
        $existing = Payment::query()->where('idempotency_key', $key)->first();

        if ($existing !== null) {
            return redirect()
                ->route('admin.payments.show', $existing)
                ->with('warning', 'این پرداخت قبلاً با همین درخواست ثبت شده بود؛ دوباره ثبت نشد.');
        }

        $appointment = Appointment::query()->findOrFail((int) $validated['appointment_id']);

        $amountToman = (float) $validated['amount_toman'];
        $amountRial = round($amountToman * 10, 2);
        $paidAt = isset($validated['paid_at']) ? Carbon::parse($validated['paid_at']) : now();

        try {
            $payment = DB::transaction(function () use ($validated, $appointment, $amountRial, $paidAt, $key): Payment {
                return Payment::query()->create([
                    'appointment_id' => (int) $appointment->id,
                    'gateway' => null,
                    'gateway_transaction_id' => null,
                    'authority' => null,
                    'ref_id' => $validated['ref_id'] ?? null,
                    'idempotency_key' => $key,
                    'amount' => $amountRial,
                    'currency' => 'IRR',
                    'type' => $validated['type'],
                    'payment_method' => $validated['payment_method'],
                    'status' => PaymentStatus::PAID->value,
                    'paid_at' => $paidAt,
                    'recorded_by_staff_user_id' => auth('staff')->id(),
                ]);
            });
        } catch (QueryException $exception) {
            $existing = Payment::query()->where('idempotency_key', $key)->first();

            if ($existing !== null) {
                return redirect()
                    ->route('admin.payments.show', $existing)
                    ->with('warning', 'این پرداخت قبلاً با همین درخواست ثبت شده بود؛ دوباره ثبت نشد.');
            }

            throw $exception;
        }

        $this->writeAuditLog(
            $request,
            'payment.recorded',
            $payment,
            (int) $appointment->patient_id,
            [],
            [
                'payment_id' => (int) $payment->id,
                'appointment_id' => (int) $appointment->id,
                'booking_code' => $appointment->booking_code,
                'amount_toman' => $amountToman,
                'amount_rial' => $amountRial,
                'payment_method' => $payment->payment_method,
                'type' => $payment->type,
                'ref_id' => $payment->ref_id,
                'paid_at' => $paidAt->toDateTimeString(),
            ],
        );

        return redirect()
            ->route('admin.payments.show', $payment)
            ->with('success', 'پرداخت حضوری به مبلغ ' . number_format((int) round($amountToman)) . ' تومان ثبت شد.');
    }

    public function show(Payment $payment): View
    {
        $payment->load([
            'appointment' => static function ($q): void {
                $q->with([
                    'patient' => static fn ($pq) => $pq->withTrashed(),
                    'service' => static fn ($sq) => $sq->withTrashed(),
                    'clinic_branch',
                ]);
            },
            'recorded_by_staff_user',
            'refunds' => static fn ($q) => $q->orderByDesc('id'),
        ]);

        $appointment = $payment->appointment;
        $patient = $appointment?->patient;

        $processed = 0;
        $pending = 0;

        foreach ($payment->refunds as $refund) {
            $statusValue = $refund->status instanceof \BackedEnum ? $refund->status->value : (string) $refund->status;

            if ($statusValue === RefundStatus::PROCESSED->value) {
                $processed += (int) $refund->amount;
            } elseif ($statusValue === RefundStatus::PENDING->value) {
                $pending += (int) $refund->amount;
            }
        }

        // Exact integer Rial arithmetic (no float drift) for refundable balance.
        $refundableRial = max(0, (int) $payment->amount - $processed - $pending);
        $refundableToman = intdiv($refundableRial, 10);

        $staff = auth('staff')->user();
        $canManageRefunds = $staff !== null
            && method_exists($staff, 'hasPermission')
            && $staff->hasPermission('refunds.manage');

        $paymentStatusValue = $payment->status instanceof \BackedEnum ? $payment->status->value : (string) $payment->status;
        $refundableStatus = in_array($paymentStatusValue, [
            PaymentStatus::PAID->value,
            PaymentStatus::PARTIALLY_REFUNDED->value,
        ], true);

        return view('admin.pages.payments.show', array_merge([
            'payment' => $payment,
            'appointment' => $appointment,
            'patient' => $patient,
            'processedRial' => $processed,
            'pendingRial' => $pending,
            'refundableToman' => $refundableToman,
            'canManageRefunds' => $canManageRefunds,
            'refundableStatus' => $refundableStatus,
            'refundToken' => (string) Str::uuid(),
            'methodLabels' => $this->methodLabels(),
            'typeLabels' => $this->typeLabels(),
            'statusLabels' => $this->statusLabels(),
        ], $this->adminLayoutData()));
    }

    /**
     * GET /admin/payments/{payment}/receipt — standalone printable payment receipt.
     *
     * Renders resources/views/admin/pages/payments/receipt.blade.php (A4 RTL, @media print).
     * Amounts are stored in IRR and printed in Toman (Rials / 10).
     */
    public function receipt(Payment $payment): View
    {
        $payment->load([
            'appointment' => static function ($q): void {
                $q->with([
                    'patient' => static fn ($pq) => $pq->withTrashed(),
                    'service' => static fn ($sq) => $sq->withTrashed(),
                    'clinic_branch',
                ]);
            },
            'recorded_by_staff_user',
            'refunds' => static fn ($q) => $q->orderByDesc('id'),
        ]);

        $appointment = $payment->appointment;
        $patient = $appointment?->patient;

        $processed = 0;
        $pending = 0;

        foreach ($payment->refunds as $refund) {
            $refundStatus = $refund->status instanceof \BackedEnum ? $refund->status->value : (string) $refund->status;

            if ($refundStatus === RefundStatus::PROCESSED->value) {
                $processed += (int) $refund->amount;
            } elseif ($refundStatus === RefundStatus::PENDING->value) {
                $pending += (int) $refund->amount;
            }
        }

        $paidToman = $this->toToman((int) $payment->amount, (string) $payment->currency);
        $processedToman = $this->toToman($processed, (string) $payment->currency);
        $pendingToman = $this->toToman($pending, (string) $payment->currency);

        $clinicName = ClinicSetting::query()->where('key', 'clinic_name')->value('value');
        $clinicName = is_string($clinicName) && trim($clinicName) !== ''
            ? trim($clinicName)
            : 'مرکز تصویربرداری پزشکی تابان';

        $paymentStatusValue = $payment->status instanceof \BackedEnum ? $payment->status->value : (string) $payment->status;

        return view('admin.pages.payments.receipt', [
            'payment' => $payment,
            'appointment' => $appointment,
            'patient' => $patient,
            'paidToman' => $paidToman,
            'processedToman' => $processedToman,
            'pendingToman' => $pendingToman,
            'receiptNumber' => 'PAY-' . str_pad((string) $payment->id, 6, '0', STR_PAD_LEFT),
            'paymentStatusValue' => $paymentStatusValue,
            'clinicName' => $clinicName,
            'methodLabels' => $this->methodLabels(),
            'typeLabels' => $this->typeLabels(),
            'statusLabels' => $this->statusLabels(),
        ]);
    }

    /**
     * Convert a stored amount to Toman (IRR rows are divided by 10).
     */
    private function toToman(int|float $amount, string $currency = 'IRR'): int
    {
        return strtoupper($currency) === 'IRR'
            ? intdiv((int) $amount, 10)
            : (int) $amount;
    }

    /**
     * POST /admin/payments/{payment}/refunds
     * Creates a pending refund (idempotent per request_token).
     *
     * H-01 / H-02: everything happens inside ONE DB::transaction on the locked
     * payment row (payments -> refunds lock order), using exact integer Rial
     * arithmetic; the audit log row is written in the same transaction.
     */
    public function storeRefund(Request $request, Payment $payment): RedirectResponse
    {
        $request->merge([
            'amount_toman' => PersianDigits::toLatin(trim((string) $request->input('amount_toman', ''))),
            'gateway_refund_id' => trim((string) $request->input('gateway_refund_id', '')) ?: null,
            'request_token' => trim((string) $request->input('request_token', '')),
        ]);

        $validated = $request->validate([
            // Integer Toman only — converted to integer Rials by string math (no float).
            'amount_toman' => ['required', 'numeric', 'regex:/^\d+$/'],
            'reason' => ['required', 'string', 'min:3', 'max:255'],
            'gateway_refund_id' => ['nullable', 'string', 'max:100'],
            'request_token' => ['required', 'string', 'max:64'],
        ], [
            'amount_toman.required' => 'مبلغ استرداد را به تومان وارد کنید.',
            'amount_toman.numeric' => 'مبلغ استرداد باید عدد صحیح به تومان باشد.',
            'amount_toman.regex' => 'مبلغ استرداد باید عدد صحیح به تومان باشد.',
            'reason.required' => 'دلیل استرداد را بنویسید.',
            'reason.min' => 'دلیل استرداد باید حداقل ۳ کاراکتر باشد.',
            'reason.max' => 'دلیل استرداد حداکثر ۲۵۵ کاراکتر است.',
            'request_token.required' => 'فیلد یکتاسازی درخواست ارسال نشده است؛ صفحه را دوباره باز کنید.',
        ]);

        $amountTomanRaw = (string) $validated['amount_toman'];

        if (strlen(ltrim($amountTomanRaw, '0')) > 13 || (int) $amountTomanRaw > 100000000000) {
            throw ValidationException::withMessages([
                'amount_toman' => 'مبلغ استرداد بیش از حد مجاز است.',
            ]);
        }

        $amountToman = (int) $amountTomanRaw;
        $amountRial = $amountToman * 10;
        $token = (string) $validated['request_token'];
        $staffId = auth('staff')->id() !== null ? (int) auth('staff')->id() : null;

        if ($amountRial <= 0) {
            throw ValidationException::withMessages([
                'amount_toman' => 'مبلغ استرداد باید حداقل ۱ تومان باشد.',
            ]);
        }

        try {
            $result = DB::transaction(function () use ($request, $payment, $validated, $amountRial, $amountToman, $token, $staffId): array {
            // Canonical lock order: payments -> refunds.
            $lockedPayment = Payment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();

            // Idempotency: a duplicate submit with the same request_token returns
            // the refund created the first time (never a second row).
            $existing = Refund::query()->where('request_token', $token)->first();

            if ($existing !== null) {
                if ((int) $existing->payment_id === (int) $lockedPayment->id) {
                    return ['outcome' => 'duplicate', 'refund' => $existing];
                }

                throw ValidationException::withMessages([
                    'request_token' => 'این کلید یکتاسازی قبلاً برای درخواست دیگری استفاده شده است؛ صفحه را دوباره باز کنید.',
                ]);
            }

            $paymentStatusValue = $this->enumValue($lockedPayment->status);

            if (! in_array($paymentStatusValue, [
                PaymentStatus::PAID->value,
                PaymentStatus::PARTIALLY_REFUNDED->value,
            ], true)) {
                return ['outcome' => 'invalid_status'];
            }

            $refunds = Refund::query()
                ->where('payment_id', $lockedPayment->id)
                ->lockForUpdate()
                ->get();

            $reservedRial = 0;

            foreach ($refunds as $existingRefund) {
                $existingStatus = $this->enumValue($existingRefund->status);

                if (in_array($existingStatus, [RefundStatus::PENDING->value, RefundStatus::PROCESSED->value], true)) {
                    $reservedRial += (int) $existingRefund->amount;
                }
            }

            $paymentAmountRial = (int) $lockedPayment->amount;
            $refundableRial = max(0, $paymentAmountRial - $reservedRial);

            if ($amountRial > $refundableRial) {
                throw ValidationException::withMessages([
                    'amount_toman' => 'مبلغ استرداد بیشتر از مانده قابل استرداد (' . number_format(intdiv($refundableRial, 10)) . ' تومان) است.',
                ]);
            }

            $refund = Refund::query()->create([
                'payment_id' => (int) $lockedPayment->id,
                'amount' => $amountRial,
                'gateway_refund_id' => $validated['gateway_refund_id'] ?? null,
                'status' => RefundStatus::PENDING->value,
                'reason' => $validated['reason'],
                'request_token' => $token,
                'processed_at' => null,
                'gateway_response' => [
                    'created_by_staff_user_id' => $staffId,
                    'created_via' => 'admin_panel',
                ],
            ]);

            $patientId = (int) (Appointment::query()->whereKey($lockedPayment->appointment_id)->value('patient_id') ?? 0) ?: null;

            // Audit log written INSIDE the same transaction (atomic with the refund).
            $this->writeAuditLog(
                $request,
                'refund.created',
                $refund,
                $patientId,
                [],
                [
                    'refund_id' => (int) $refund->id,
                    'payment_id' => (int) $lockedPayment->id,
                    'amount_toman' => $amountToman,
                    'amount_rial' => $amountRial,
                    'reason' => $refund->reason,
                    'status' => RefundStatus::PENDING->value,
                ],
            );

            return ['outcome' => 'created', 'refund' => $refund];
            });
        } catch (QueryException $exception) {
            // Concurrent duplicate submit with the same request_token: the unique
            // index on refunds.request_token caught the race -> return cleanly.
            $existing = Refund::query()->where('request_token', $token)->first();

            if ($existing !== null && (int) $existing->payment_id === (int) $payment->id) {
                return back()->with('warning', 'این درخواست استرداد قبلاً ثبت شده بود؛ دوباره ثبت نشد.');
            }

            throw $exception;
        }

        if (($result['outcome'] ?? '') === 'duplicate') {
            return back()->with('warning', 'این درخواست استرداد قبلاً ثبت شده بود؛ دوباره ثبت نشد.');
        }

        if (($result['outcome'] ?? '') === 'invalid_status') {
            return back()->with('error', 'فقط برای پرداخت‌های پرداخت‌شده یا استرداد جزئی‌شده می‌توان استرداد ثبت کرد.');
        }

        return back()->with('success', 'درخواست استرداد به مبلغ ' . number_format($amountToman) . ' تومان ثبت شد و در انتظار پردازش است.');
    }

    /**
     * PATCH /admin/refunds/{refund}
     * Advances a refund through its state machine and recomputes the payment status.
     *
     * H-03 / H-04: locks Payment then Refund (canonical order payments -> refunds)
     * inside ONE DB::transaction, rejects invalid transitions, recomputes totals
     * with exact integer Rial arithmetic, and writes the audit log atomically.
     *
     * Existing RefundStatus values: pending -> processed | failed; processed and
     * failed are terminal (no further transitions).
     */
    public function updateRefund(Request $request, Refund $refund): RedirectResponse
    {
        $validated = $request->validate([
            'status' => ['required', 'string', Rule::in([RefundStatus::PROCESSED->value, RefundStatus::FAILED->value])],
            'gateway_refund_id' => ['nullable', 'string', 'max:100'],
        ], [
            'status.required' => 'نتیجهٔ استرداد را انتخاب کنید.',
            'status.in' => 'وضعیت انتخاب‌شده معتبر نیست.',
            'gateway_refund_id.max' => 'کد مرجع استرداد حداکثر ۱۰۰ کاراکتر است.',
        ]);

        $newStatus = (string) $validated['status'];
        $gatewayRefundId = trim((string) ($validated['gateway_refund_id'] ?? ''));
        $staffId = auth('staff')->id() !== null ? (int) auth('staff')->id() : null;
        $paymentId = (int) $refund->payment_id;
        $refundId = (int) $refund->id;

        $allowedTransitions = [
            RefundStatus::PENDING->value => [RefundStatus::PROCESSED->value, RefundStatus::FAILED->value],
            RefundStatus::PROCESSED->value => [],
            RefundStatus::FAILED->value => [],
        ];

        $statusLabels = [
            RefundStatus::PENDING->value => 'در انتظار پردازش',
            RefundStatus::PROCESSED->value => 'انجام‌شده',
            RefundStatus::FAILED->value => 'ناموفق',
        ];

        $result = DB::transaction(function () use ($request, $paymentId, $refundId, $newStatus, $gatewayRefundId, $staffId, $allowedTransitions): array {
            // Canonical lock order: payments -> refunds.
            $lockedPayment = Payment::query()->whereKey($paymentId)->lockForUpdate()->first();
            $lockedRefund = Refund::query()->whereKey($refundId)->lockForUpdate()->first();

            if ($lockedPayment === null || $lockedRefund === null || (int) $lockedRefund->payment_id !== (int) $lockedPayment->id) {
                return ['outcome' => 'not_found'];
            }

            $oldRefundStatus = $this->enumValue($lockedRefund->status);

            if ($oldRefundStatus === $newStatus) {
                return ['outcome' => 'same'];
            }

            $allowedNext = $allowedTransitions[$oldRefundStatus] ?? [];

            if (! in_array($newStatus, $allowedNext, true)) {
                return ['outcome' => 'invalid_transition', 'from' => $oldRefundStatus, 'to' => $newStatus];
            }

            $oldPaymentStatus = $this->enumValue($lockedPayment->status);
            $response = is_array($lockedRefund->gateway_response) ? $lockedRefund->gateway_response : [];

            $lockedRefund->status = $newStatus;

            if ($gatewayRefundId !== '') {
                $lockedRefund->gateway_refund_id = $gatewayRefundId;
            }

            if ($newStatus === RefundStatus::PROCESSED->value) {
                $lockedRefund->processed_at = now();
                $response['processed_by_staff_user_id'] = $staffId;
                $response['processed_at'] = now()->toDateTimeString();
            } else {
                $lockedRefund->processed_at = null;
                $response['failed_by_staff_user_id'] = $staffId;
                $response['failed_at'] = now()->toDateTimeString();
            }

            $lockedRefund->gateway_response = $response;
            $lockedRefund->save();

            // Exact integer Rial totals (no float arithmetic).
            $processedTotal = 0;
            $processedRows = Refund::query()
                ->where('payment_id', $lockedPayment->id)
                ->where('status', RefundStatus::PROCESSED->value)
                ->get(['amount']);

            foreach ($processedRows as $row) {
                $processedTotal += (int) $row->amount;
            }

            $paymentAmountRial = (int) $lockedPayment->amount;

            if ($paymentAmountRial > 0 && $processedTotal >= $paymentAmountRial) {
                $computed = PaymentStatus::REFUNDED->value;
            } elseif ($processedTotal > 0) {
                $computed = PaymentStatus::PARTIALLY_REFUNDED->value;
            } else {
                $computed = PaymentStatus::PAID->value;
            }

            $lockedPayment->status = $computed;
            $lockedPayment->save();

            $action = $newStatus === RefundStatus::PROCESSED->value ? 'refund.processed' : 'refund.failed';
            $patientId = (int) (Appointment::query()->whereKey($lockedPayment->appointment_id)->value('patient_id') ?? 0) ?: null;

            $this->writeAuditLog(
                $request,
                $action,
                $lockedRefund,
                $patientId,
                [
                    'refund_status' => $oldRefundStatus,
                    'payment_status' => $oldPaymentStatus,
                ],
                [
                    'refund_id' => (int) $lockedRefund->id,
                    'payment_id' => (int) $lockedPayment->id,
                    'refund_status' => $newStatus,
                    'payment_status' => $computed,
                    'gateway_refund_id' => $lockedRefund->gateway_refund_id,
                ],
            );

            return ['outcome' => 'updated', 'payment_status' => $computed];
        });

        $outcome = (string) ($result['outcome'] ?? '');

        if ($outcome === 'not_found') {
            abort(404);
        }

        if ($outcome === 'same') {
            return back()->with('warning', 'وضعیت این استرداد از قبل همین بوده است.');
        }

        if ($outcome === 'invalid_transition') {
            $fromLabel = $statusLabels[(string) ($result['from'] ?? '')] ?? (string) ($result['from'] ?? '');
            $toLabel = $statusLabels[(string) ($result['to'] ?? '')] ?? (string) ($result['to'] ?? '');

            return back()->with('error', 'تغییر وضعیت استرداد از «' . $fromLabel . '» به «' . $toLabel . '» مجاز نیست؛ استردادهای انجام‌شده یا ناموفق وضعیت نهایی دارند.');
        }

        $label = $newStatus === RefundStatus::PROCESSED->value ? 'انجام شد' : 'ناموفق شد';

        return back()->with('success', 'استرداد ' . $label . ' و وضعیت پرداخت به‌روزرسانی شد.');
    }

    private function enumValue(mixed $value): string
    {
        return $value instanceof \BackedEnum ? (string) $value->value : (string) $value;
    }

    /**
     * Remaining unpaid amount of an appointment in Toman (IRR / 10).
     */
    private function remainingToman(Appointment $appointment): int
    {
        $finalPrice = (float) ($appointment->final_price_snapshot ?: $appointment->service_price_snapshot);

        $paid = (float) Payment::query()
            ->where('appointment_id', $appointment->id)
            ->where('status', PaymentStatus::PAID->value)
            ->where('currency', 'IRR')
            ->sum('amount');

        return (int) max(0, round(($finalPrice - $paid) / 10));
    }

    /**
     * @return array<int, string>
     */
    private function searchTerms(string $search): array
    {
        $normalized = PersianDigits::toLatin($search);
        $terms = preg_split('/\s+/u', trim($normalized), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return array_slice($terms, 0, 4);
    }

    private function parseDate(mixed $value): ?Carbon
    {
        if (! is_string($value)) {
            return null;
        }

        $value = trim(PersianDigits::toLatin($value));

        if ($value === '') {
            return null;
        }

        try {
            return Carbon::parse($value);
        } catch (Throwable) {
            return null;
        }
    }

    private function positiveIntOrNull(mixed $value): ?int
    {
        if (! is_numeric($value)) {
            return null;
        }

        $int = (int) $value;

        return $int > 0 ? $int : null;
    }

    /**
     * @return array<string, string>
     */
    private function statusLabels(): array
    {
        return [
            'pending' => 'در انتظار پرداخت',
            'paid' => 'پرداخت شده',
            'failed' => 'ناموفق',
            'cancelled' => 'لغو شده',
            'refunded' => 'مسترد شده',
            'partially_refunded' => 'استرداد جزئی',
        ];
    }

    /**
     * @return array<string, string>
     */
    private function methodLabels(): array
    {
        return [
            'gateway' => 'درگاه آنلاین',
            'pos' => 'کارت‌خوان POS',
            'cash' => 'نقدی',
            'card_to_card' => 'کارت‌به‌کارت',
            'other' => 'سایر',
        ];
    }

    /**
     * @return array<string, string>
     */
    private function inPersonMethodLabels(): array
    {
        return [
            'pos' => 'کارت‌خوان POS',
            'cash' => 'نقدی',
            'card_to_card' => 'کارت‌به‌کارت',
        ];
    }

    /**
     * @return array<string, string>
     */
    private function typeLabels(): array
    {
        return [
            'deposit' => 'بیعانه',
            'settlement' => 'تسویه',
            'full' => 'پرداخت کامل',
            'other' => 'سایر',
        ];
    }
}
