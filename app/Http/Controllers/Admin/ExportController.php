<?php

namespace App\Http\Controllers\Admin;

use App\Enums\AppointmentStatus;
use App\Http\Controllers\Admin\Concerns\InteractsWithAdminPanel;
use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\AuditLog;
use App\Models\InsuranceCompany;
use App\Models\PatientInsurance;
use App\Models\Payment;
use App\Models\Refund;
use App\Support\CsvSanitizer;
use App\Support\JalaliDate;
use App\Support\PersianDigits;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Streamed CSV (Excel-friendly) exports for the TABAN admin panel.
 *
 * Every download:
 *   - is streamed with response()->streamDownload() so large tables never sit in memory
 *   - starts with the UTF-8 BOM (\xEF\xBB\xBF) so Microsoft Excel opens Persian text
 *     without mojibake (Ù…Ø±Ú©Ø² ...)
 *   - neutralises CSV formula injection (I-04): any cell whose first character OR
 *     first non-whitespace character (after trimming ASCII + Unicode whitespace,
 *     e.g. "  =cmd|' /C calc'!A0") is =, +, -, @, TAB or CR/LF is prefixed with a
 *     single quote ('). See App\Support\CsvSanitizer.
 *   - sanitises the download filename (F-02) to a safe ASCII name, so it can never
 *     break out of the Content-Disposition header or add path traversal segments.
 *   - re-checks the exact same permission as its route (defence in depth)
 *   - writes accurate two-phase audit rows (F-03) without buffering the stream:
 *       export.initiated  — written BEFORE streaming starts, rows = matching row count
 *       export.downloaded — written AFTER the last row is flushed, rows = rows actually
 *                           written to the response (+ completed flag)
 *     Both carry resource = appointments|payments|insurances|audit_logs + non-sensitive
 *     filters (never free-text search).
 *
 * Empty questions / missing relations are always rendered as an empty string, never as
 * an error, and every eager-load closure below is type-hint free ($q) so Laravel can
 * never hit the EloquentBuilder-in-with() bug fixed in origin/main (15ecd50).
 */
class ExportController extends Controller
{
    use InteractsWithAdminPanel;

    /** @var array<int, string> */
    private const APPOINTMENT_STATUSES = [
        'pending', 'awaiting_call', 'confirmed', 'checked_in',
        'in_progress', 'completed', 'cancelled', 'no_show',
    ];

    /** @var array<int, string> */
    private const PAYMENT_STATUSES = [
        'pending', 'paid', 'failed', 'cancelled', 'refunded', 'partially_refunded',
    ];

    /** @var array<int, string> */
    private const PAYMENT_METHODS = [
        'gateway', 'pos', 'cash', 'card_to_card', 'other',
    ];

    /** Keys (substring match, case-insensitive) whose values are redacted in audit CSV. */
    private const SENSITIVE_KEY_NEEDLES = [
        'password', 'passwd', 'token', 'secret', 'api_key', 'apikey', 'authorization',
        'cookie', 'otp', 'cvv', 'cvc', 'card_number', 'cardnumber', 'private_key',
        'credential',
    ];

    // =====================================================================
    //  GET /admin/exports/appointments
    // =====================================================================

    public function appointments(Request $request): StreamedResponse
    {
        $this->authorizeAny(['appointments.view']);

        $status = trim((string) $request->query('status', ''));

        if (! in_array($status, self::APPOINTMENT_STATUSES, true)) {
            $status = '';
        }

        $awaitingCallOnly = $request->boolean('awaiting_call')
            || $request->query('filter') === 'awaiting_call';

        $categoryId = $this->positiveIntOrNull($request->query('category_id'));
        $branchId = $this->positiveIntOrNull($request->query('branch_id'))
            ?? $this->positiveIntOrNull($request->query('clinic_branch_id'));
        $dateFrom = $this->parseDate($request->query('date_from'));
        $dateTo = $this->parseDate($request->query('date_to'));
        $search = trim((string) $request->query('q', ''));

        $query = Appointment::query()->with([
            'patient' => static fn ($q) => $q->withTrashed(),
            'service' => static fn ($q) => $q->withTrashed()->with('service_category'),
            'clinic_branch',
            'doctor_profile.staff_user',
            'device' => static fn ($q) => $q->withTrashed(),
        ]);

        if ($awaitingCallOnly) {
            $query->where('status', AppointmentStatus::AWAITING_CALL->value);
        } elseif ($status !== '') {
            $query->where('status', $status);
        }

        if ($categoryId !== null) {
            $query->whereHas('service', static function (EloquentBuilder $serviceQuery) use ($categoryId): void {
                $serviceQuery->where('service_category_id', $categoryId);
            });
        }

        if ($branchId !== null) {
            $query->where('clinic_branch_id', $branchId);
        }

        if ($dateFrom !== null) {
            $query->whereDate('starts_at', '>=', $dateFrom->toDateString());
        }

        if ($dateTo !== null) {
            $query->whereDate('starts_at', '<=', $dateTo->toDateString());
        }

        if ($search !== '') {
            $this->applyAppointmentSearch($query, $search);
        }

        $total = (clone $query)->count();

        $headers = [
            'کد نوبت',
            'تاریخ (شمسی)',
            'روز هفته',
            'ساعت شروع',
            'ساعت پایان',
            'نام بیمار',
            'موبایل بیمار',
            'کد ملی بیمار',
            'شماره پرونده',
            'خدمت',
            'دسته خدمت',
            'شعبه',
            'پزشک',
            'دستگاه',
            'منبع رزرو',
            'وضعیت',
            'اولویت',
            'مبلغ خدمت (تومان)',
            'تخفیف (تومان)',
            'سهم بیمه (تومان)',
            'مبلغ نهایی (تومان)',
            'تماس پذیرش',
            'کد رهگیری ارجاع',
            'پزشک ارجاع‌کننده',
            'تاریخ ثبت (شمسی)',
        ];

        $rows = function () use ($query): \Generator {
            // lazyByIdDesc() paginates by primary key (no orderBy on other columns, so
            // rows can never be skipped or duplicated across chunks) and still eager
            // loads every relation in batches of 500.
            foreach ($query->lazyByIdDesc(500) as $appointment) {
                yield $this->appointmentRow($appointment);
            }
        };

        $auditContext = $this->exportAuditContext($request);
        $filters = array_filter([
            'status' => $awaitingCallOnly ? 'awaiting_call' : $status,
            'category_id' => $categoryId,
            'branch_id' => $branchId,
            'date_from' => $dateFrom?->toDateString(),
            'date_to' => $dateTo?->toDateString(),
        ], static fn ($value): bool => $value !== null && $value !== '');

        $this->recordExportEvent('export.initiated', $auditContext, 'appointments', ['rows' => (int) $total] + $filters);

        return $this->streamCsv(
            'taban-appointments-' . now()->format('Ymd-His') . '.csv',
            $headers,
            $rows(),
            $this->exportCompletionRecorder('appointments', $auditContext, $filters, (int) $total),
        );
    }

    // =====================================================================
    //  GET /admin/exports/payments
    // =====================================================================

    public function payments(Request $request): StreamedResponse
    {
        $this->authorizeAny(['payments.view']);

        $status = trim((string) $request->query('status', ''));

        if (! in_array($status, self::PAYMENT_STATUSES, true)) {
            $status = '';
        }

        $method = trim((string) $request->query('payment_method', ''));

        if (! in_array($method, self::PAYMENT_METHODS, true)) {
            $method = '';
        }

        $branchId = $this->positiveIntOrNull($request->query('branch_id'))
            ?? $this->positiveIntOrNull($request->query('clinic_branch_id'));
        $dateFrom = $this->parseDate($request->query('date_from'));
        $dateTo = $this->parseDate($request->query('date_to'));
        $search = trim((string) $request->query('q', ''));

        $query = Payment::query()->with([
            'appointment' => static function ($q): void {
                $q->with([
                    'patient' => static fn ($pq) => $pq->withTrashed(),
                    'service' => static fn ($sq) => $sq->withTrashed(),
                    'clinic_branch',
                ]);
            },
            'recorded_by_staff_user',
        ]);

        if ($status !== '') {
            $query->where('status', $status);
        }

        if ($method !== '') {
            $query->where('payment_method', $method);
        }

        if ($branchId !== null) {
            $query->whereHas('appointment', static function (EloquentBuilder $appointmentQuery) use ($branchId): void {
                $appointmentQuery->where('clinic_branch_id', $branchId);
            });
        }

        if ($dateFrom !== null) {
            $query->whereRaw('DATE(COALESCE(paid_at, created_at)) >= ?', [$dateFrom->toDateString()]);
        }

        if ($dateTo !== null) {
            $query->whereRaw('DATE(COALESCE(paid_at, created_at)) <= ?', [$dateTo->toDateString()]);
        }

        if ($search !== '') {
            $this->applyPaymentSearch($query, $search);
        }

        $total = (clone $query)->count();

        $headers = [
            'شناسه پرداخت',
            'تاریخ پرداخت (شمسی)',
            'ساعت پرداخت',
            'کد نوبت',
            'نام بیمار',
            'موبایل بیمار',
            'خدمت',
            'شعبه',
            'مبلغ (تومان)',
            'ارز',
            'روش پرداخت',
            'نوع پرداخت',
            'وضعیت',
            'شماره پیگیری / مرجع',
            'شناسه تراکنش درگاه',
            'ثبت‌کننده',
            'تاریخ ثبت (شمسی)',
        ];

        $rows = function () use ($query): \Generator {
            foreach ($query->lazyByIdDesc(500) as $payment) {
                yield $this->paymentRow($payment);
            }
        };

        $auditContext = $this->exportAuditContext($request);
        $filters = array_filter([
            'status' => $status,
            'payment_method' => $method,
            'branch_id' => $branchId,
            'date_from' => $dateFrom?->toDateString(),
            'date_to' => $dateTo?->toDateString(),
        ], static fn ($value): bool => $value !== null && $value !== '');

        $this->recordExportEvent('export.initiated', $auditContext, 'payments', ['rows' => (int) $total] + $filters);

        return $this->streamCsv(
            'taban-payments-' . now()->format('Ymd-His') . '.csv',
            $headers,
            $rows(),
            $this->exportCompletionRecorder('payments', $auditContext, $filters, (int) $total),
        );
    }

    // =====================================================================
    //  GET /admin/exports/insurances
    // =====================================================================

    public function insurances(Request $request): StreamedResponse
    {
        $this->authorizeAny(['insurances.manage', 'patients.view']);

        $search = trim((string) $request->query('q', ''));

        $query = InsuranceCompany::query()->withCount([
            'patient_insurances',
            'patient_insurances as primary_patient_insurances_count' => static fn ($q) => $q->where('is_primary', true),
        ]);

        if ($search !== '') {
            $like = '%' . PersianDigits::toLatin($search) . '%';

            $query->where(function (EloquentBuilder $q) use ($like): void {
                $q->where('name', 'like', $like)
                    ->orWhere('code', 'like', $like)
                    ->orWhere('phone', 'like', $like);
            });
        }

        $companies = $query->orderBy('name')->get();

        /** @var array<int, int> $patientsByCompany */
        $patientsByCompany = [];

        $patientCounts = PatientInsurance::query()
            ->selectRaw('insurance_company_id, COUNT(DISTINCT patient_id) as patients_count')
            ->groupBy('insurance_company_id')
            ->get();

        foreach ($patientCounts as $row) {
            $patientsByCompany[(int) $row->insurance_company_id] = (int) $row->patients_count;
        }

        /** @var array<int, object> $appointmentTotals */
        $appointmentTotals = [];

        $appointmentRows = DB::table('appointments as a')
            ->join('patient_insurances as pi', 'pi.id', '=', 'a.patient_insurance_id')
            ->selectRaw(
                'pi.insurance_company_id as company_id, '
                . 'COUNT(*) as appointments_count, '
                . 'COALESCE(SUM(a.insurance_share_amount), 0) as insurance_share_sum, '
                . 'COALESCE(SUM(a.final_price_snapshot), 0) as final_price_sum'
            )
            ->groupBy('pi.insurance_company_id')
            ->get();

        foreach ($appointmentRows as $row) {
            $appointmentTotals[(int) $row->company_id] = $row;
        }

        $headers = [
            'نام شرکت بیمه',
            'کد',
            'تلفن',
            'وضعیت',
            'تعداد بیمه‌نامه‌ها',
            'بیمه‌نامه‌های اصلی',
            'تعداد بیماران',
            'نوبت‌های ثبت‌شده با این بیمه',
            'جمع سهم بیمه (تومان)',
            'جمع مبلغ نهایی نوبت‌ها (تومان)',
        ];

        $rows = [];

        foreach ($companies as $company) {
            $totals = $appointmentTotals[(int) $company->id] ?? null;

            $rows[] = [
                (string) $company->name,
                (string) ($company->code ?? ''),
                (string) ($company->phone ?? ''),
                $company->is_active ? 'فعال' : 'غیرفعال',
                (string) (int) $company->patient_insurances_count,
                (string) (int) $company->primary_patient_insurances_count,
                (string) (int) ($patientsByCompany[(int) $company->id] ?? 0),
                (string) (int) ($totals->appointments_count ?? 0),
                $this->toman((float) ($totals->insurance_share_sum ?? 0), 'IRR'),
                $this->toman((float) ($totals->final_price_sum ?? 0), 'IRR'),
            ];
        }

        $auditContext = $this->exportAuditContext($request);

        $this->recordExportEvent('export.initiated', $auditContext, 'insurances', ['rows' => count($rows)]);

        return $this->streamCsv(
            'taban-insurances-' . now()->format('Ymd-His') . '.csv',
            $headers,
            $rows,
            $this->exportCompletionRecorder('insurances', $auditContext, [], count($rows)),
        );
    }

    // =====================================================================
    //  GET /admin/exports/audit-logs
    // =====================================================================

    public function auditLogs(Request $request): StreamedResponse
    {
        $this->authorizeAny(['audit_logs.view']);

        $action = trim((string) $request->query('action', ''));
        $staffUserId = $this->positiveIntOrNull($request->query('staff_user_id'));
        $branchId = $this->positiveIntOrNull($request->query('branch_id'))
            ?? $this->positiveIntOrNull($request->query('clinic_branch_id'));
        $dateFrom = $this->parseDate($request->query('date_from'));
        $dateTo = $this->parseDate($request->query('date_to'));

        $query = AuditLog::query()->with([
            'staff_user' => static fn ($q) => $q->withTrashed(),
            'patient' => static fn ($q) => $q->withTrashed(),
        ]);

        if ($action !== '') {
            $query->where('action', 'like', '%' . PersianDigits::toLatin($action) . '%');
        }

        if ($staffUserId !== null) {
            $query->where('staff_user_id', $staffUserId);
        }

        if ($dateFrom !== null) {
            $query->whereDate('created_at', '>=', $dateFrom->toDateString());
        }

        if ($dateTo !== null) {
            $query->whereDate('created_at', '<=', $dateTo->toDateString());
        }

        if ($branchId !== null) {
            // audit_logs has no clinic_branch_id column: scope by the branch of the
            // auditable row (appointments, their payments and their refunds).
            $appointmentIds = Appointment::query()
                ->where('clinic_branch_id', $branchId)
                ->select('id');

            $paymentIds = Payment::query()
                ->whereIn('appointment_id', Appointment::query()->where('clinic_branch_id', $branchId)->select('id'))
                ->select('id');

            $refundIds = Refund::query()
                ->whereIn('payment_id', Payment::query()->whereIn('appointment_id', Appointment::query()->where('clinic_branch_id', $branchId)->select('id'))->select('id'))
                ->select('id');

            $query->where(function (EloquentBuilder $q) use ($appointmentIds, $paymentIds, $refundIds): void {
                $q->where(function (EloquentBuilder $inner) use ($appointmentIds): void {
                    $inner->where('auditable_type', Appointment::class)
                        ->whereIn('auditable_id', $appointmentIds);
                })->orWhere(function (EloquentBuilder $inner) use ($paymentIds): void {
                    $inner->where('auditable_type', Payment::class)
                        ->whereIn('auditable_id', $paymentIds);
                })->orWhere(function (EloquentBuilder $inner) use ($refundIds): void {
                    $inner->where('auditable_type', Refund::class)
                        ->whereIn('auditable_id', $refundIds);
                });
            });
        }

        // Freeze the audit-log export to rows that existed BEFORE this export started,
        // so the export.initiated / export.downloaded rows written by THIS request can
        // never inflate the exported snapshot / row count (F-03 accuracy).
        $maxAuditId = (int) AuditLog::query()->max('id');
        $query->where('id', '<=', $maxAuditId);

        $total = (clone $query)->count();

        $headers = [
            'تاریخ (شمسی)',
            'ساعت',
            'کد اکشن',
            'عنوان اکشن',
            'پرسنل',
            'بیمار',
            'نوع موجودیت',
            'شناسه موجودیت',
            'مقادیر قبلی',
            'مقادیر جدید',
        ];

        $rows = function () use ($query): \Generator {
            foreach ($query->lazyByIdDesc(500) as $log) {
                yield $this->auditLogRow($log);
            }
        };

        $auditContext = $this->exportAuditContext($request);
        $filters = array_filter([
            'action' => $action,
            'staff_user_id' => $staffUserId,
            'branch_id' => $branchId,
            'date_from' => $dateFrom?->toDateString(),
            'date_to' => $dateTo?->toDateString(),
        ], static fn ($value): bool => $value !== null && $value !== '');

        $this->recordExportEvent('export.initiated', $auditContext, 'audit_logs', ['rows' => (int) $total] + $filters);

        return $this->streamCsv(
            'taban-audit-logs-' . now()->format('Ymd-His') . '.csv',
            $headers,
            $rows(),
            $this->exportCompletionRecorder('audit_logs', $auditContext, $filters, (int) $total),
        );
    }

    // =====================================================================
    //  Row builders
    // =====================================================================

    /**
     * @return array<int, string>
     */
    private function appointmentRow(Appointment $appointment): array
    {
        $patient = $appointment->patient;
        $service = $appointment->service;
        $doctor = $appointment->doctor_profile;
        $doctorName = $doctor?->staff_user?->name ?? '';
        $status = $appointment->status instanceof \BackedEnum
            ? (string) $appointment->status->value
            : (string) $appointment->status;

        return [
            (string) $appointment->booking_code,
            $this->jalaliDate($appointment->starts_at),
            $appointment->starts_at ? JalaliDate::label($appointment->starts_at, 'l') : '',
            $appointment->starts_at?->format('H:i') ?? '',
            $appointment->ends_at?->format('H:i') ?? '',
            trim((string) ($patient->first_name ?? '') . ' ' . (string) ($patient->last_name ?? '')),
            (string) ($patient->phone ?? ''),
            (string) ($patient->national_code ?? ''),
            (string) ($patient->patient_code ?? ''),
            (string) ($service->name ?? ''),
            (string) ($service?->service_category?->name ?? ''),
            (string) ($appointment->clinic_branch?->name ?? ''),
            (string) $doctorName,
            (string) ($appointment->device?->name ?? ''),
            $this->appointmentSourceLabel((string) $appointment->booking_source),
            $this->appointmentStatusLabel($status),
            $this->priorityLabel((string) $appointment->priority),
            $this->toman($appointment->service_price_snapshot, (string) $appointment->currency),
            $this->toman($appointment->discount_amount, (string) $appointment->currency),
            $this->toman($appointment->insurance_share_amount, (string) $appointment->currency),
            $this->toman($appointment->final_price_snapshot, (string) $appointment->currency),
            $appointment->phone_call_completed ? 'انجام شده' : 'لازم است',
            (string) ($appointment->referral_tracking_code ?? ''),
            (string) ($appointment->referring_doctor_name ?? ''),
            $this->jalaliDate($appointment->created_at),
        ];
    }

    /**
     * @return array<int, string>
     */
    private function paymentRow(Payment $payment): array
    {
        $appointment = $payment->appointment;
        $patient = $appointment?->patient;
        $paidAt = $payment->paid_at ?? $payment->created_at;
        $status = $payment->status instanceof \BackedEnum
            ? (string) $payment->status->value
            : (string) $payment->status;
        $refId = $payment->ref_id ?: ($payment->gateway_transaction_id ?: ($payment->authority ?: ''));

        return [
            '#' . $payment->id,
            $this->jalaliDate($paidAt),
            $paidAt?->format('H:i') ?? '',
            (string) ($appointment?->booking_code ?? ''),
            trim((string) ($patient->first_name ?? '') . ' ' . (string) ($patient->last_name ?? '')),
            (string) ($patient->phone ?? ''),
            (string) ($appointment?->service?->name ?? ''),
            (string) ($appointment?->clinic_branch?->name ?? ''),
            $this->toman($payment->amount, (string) $payment->currency),
            strtoupper((string) ($payment->currency ?? 'IRR')),
            $this->paymentMethodLabel((string) $payment->payment_method),
            $this->paymentTypeLabel((string) $payment->type),
            $this->paymentStatusLabel($status),
            (string) $refId,
            (string) ($payment->gateway_transaction_id ?? ''),
            (string) ($payment->recorded_by_staff_user?->name ?? ''),
            $this->jalaliDate($payment->created_at),
        ];
    }

    /**
     * @return array<int, string>
     */
    private function auditLogRow(AuditLog $log): array
    {
        $patient = $log->patient;
        $patientName = $patient
            ? trim((string) ($patient->first_name ?? '') . ' ' . (string) ($patient->last_name ?? ''))
            : '';

        // AuditLog has $timestamps = false, so created_at is NOT cast to Carbon by
        // Eloquent — parse it explicitly before calling format().
        $createdAt = null;

        if ($log->created_at !== null && $log->created_at !== '') {
            try {
                $createdAt = $log->created_at instanceof Carbon
                    ? $log->created_at
                    : Carbon::parse((string) $log->created_at);
            } catch (Throwable) {
                $createdAt = null;
            }
        }

        $oldValues = $this->redactValues($log->old_values);
        $newValues = $this->redactValues($log->new_values);

        $oldJson = $oldValues === null
            ? ''
            : (string) (json_encode($oldValues, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '');
        $newJson = $newValues === null
            ? ''
            : (string) (json_encode($newValues, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '');

        return [
            $createdAt !== null ? $this->jalaliDate($createdAt) : '',
            $createdAt?->format('H:i:s') ?? '',
            (string) $log->action,
            $this->auditActionLabel((string) $log->action),
            (string) ($log->staff_user?->name ?? 'سیستم / مهمان'),
            $patientName,
            $this->auditableTypeLabel((string) ($log->auditable_type ?? '')),
            $log->auditable_id !== null ? (string) $log->auditable_id : '',
            $oldJson,
            $newJson,
        ];
    }

    // =====================================================================
    //  CSV streaming & injection protection
    // =====================================================================

    /**
     * @param  array<int, string>  $headers
     * @param  iterable<int, array<int, mixed>>  $rows
     * @param  (callable(int $rowsWritten, bool $completed): void)|null  $onComplete
     */
    private function streamCsv(string $filename, array $headers, iterable $rows, ?callable $onComplete = null): StreamedResponse
    {
        // F-02: never echo the raw filename into Content-Disposition.
        $safeFilename = CsvSanitizer::sanitizeFilename($filename);

        return response()->streamDownload(function () use ($headers, $rows, $onComplete): void {
            $handle = fopen('php://output', 'w');

            if ($handle === false) {
                return;
            }

            $written = 0;
            $completed = false;

            try {
                // UTF-8 BOM so Excel detects UTF-8 and renders Persian text cleanly.
                fwrite($handle, "\xEF\xBB\xBF");

                fputcsv($handle, array_map([CsvSanitizer::class, 'sanitizeCell'], $headers), ',', '"', '');

                foreach ($rows as $row) {
                    fputcsv($handle, array_map([CsvSanitizer::class, 'sanitizeCell'], $row), ',', '"', '');
                    $written++;
                }

                $completed = true;
            } finally {
                if (is_resource($handle)) {
                    fclose($handle);
                }

                // F-03: accurate downloaded event AFTER the last row is flushed
                // (rows = rows actually written, not just the pre-count).
                if ($onComplete !== null) {
                    $onComplete($written, $completed);
                }
            }
        }, $safeFilename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'no-store, no-cache, must-revalidate',
            'Pragma' => 'no-cache',
        ]);
    }

    /**
     * Snapshot of the acting staff + client address for the audit rows written before
     * and during streaming (the Request may be gone when the stream callback runs).
     *
     * @return array{staff_user_id: int|null, ip_address: string|null, user_agent: string|null}
     */
    private function exportAuditContext(Request $request): array
    {
        $staffId = auth('staff')->id();

        return [
            'staff_user_id' => $staffId ? (int) $staffId : null,
            'ip_address' => $request->ip(),
            'user_agent' => mb_substr((string) $request->userAgent(), 0, 500),
        ];
    }

    /**
     * F-03: one accurate audit_logs row for an export phase (initiated / downloaded).
     *
     * @param  array{staff_user_id: int|null, ip_address: string|null, user_agent: string|null}  $context
     * @param  array<string, mixed>  $values
     */
    private function recordExportEvent(string $action, array $context, string $resource, array $values): void
    {
        AuditLog::query()->create([
            'staff_user_id' => $context['staff_user_id'],
            'patient_id' => null,
            'action' => $action,
            'auditable_type' => null,
            'auditable_id' => null,
            'ip_address' => $context['ip_address'],
            'user_agent' => $context['user_agent'],
            'old_values' => null,
            'new_values' => array_merge([
                'resource' => $resource,
                'format' => 'csv',
            ], $values),
        ]);
    }

    /**
     * Builds the stream-completion callback that writes the export.downloaded row.
     *
     * @param  array{staff_user_id: int|null, ip_address: string|null, user_agent: string|null}  $context
     * @param  array<string, mixed>  $filters
     * @return \Closure(int $rowsWritten, bool $completed): void
     */
    private function exportCompletionRecorder(string $resource, array $context, array $filters, int $expectedRows): \Closure
    {
        return function (int $rowsWritten, bool $completed) use ($resource, $context, $filters, $expectedRows): void {
            $this->recordExportEvent('export.downloaded', $context, $resource, array_filter([
                'rows' => $rowsWritten,
                'rows_expected' => $expectedRows,
                'completed' => $completed,
            ] + $filters, static fn ($value): bool => $value !== null && $value !== ''));
        };
    }

    // =====================================================================
    //  Filters / search (same rules as the admin index screens)
    // =====================================================================

    private function applyAppointmentSearch(EloquentBuilder $query, string $search): void
    {
        $normalized = PersianDigits::toLatin($search);
        $terms = preg_split('/\s+/u', trim($normalized), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $terms = array_slice($terms, 0, 4);

        if ($terms === []) {
            return;
        }

        $query->where(function (EloquentBuilder $outer) use ($terms): void {
            foreach ($terms as $term) {
                $like = '%' . $term . '%';

                $outer->where(function (EloquentBuilder $inner) use ($like): void {
                    $inner->where('booking_code', 'like', $like)
                        ->orWhere('referral_tracking_code', 'like', $like)
                        ->orWhereHas('patient', function (EloquentBuilder $patientQuery) use ($like): void {
                            $patientQuery->withTrashed()->where(function (EloquentBuilder $patient) use ($like): void {
                                $patient->where('first_name', 'like', $like)
                                    ->orWhere('last_name', 'like', $like)
                                    ->orWhere('phone', 'like', $like)
                                    ->orWhere('national_code', 'like', $like)
                                    ->orWhere('patient_code', 'like', $like);
                            });
                        });
                });
            }
        });
    }

    private function applyPaymentSearch(EloquentBuilder $query, string $search): void
    {
        $normalized = PersianDigits::toLatin($search);
        $terms = preg_split('/\s+/u', trim($normalized), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $terms = array_slice($terms, 0, 4);

        if ($terms === []) {
            return;
        }

        foreach ($terms as $term) {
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

    // =====================================================================
    //  Audit-log redaction
    // =====================================================================

    private function redactValues(mixed $values): ?array
    {
        if ($values === null) {
            return null;
        }

        if (! is_array($values)) {
            $values = ['value' => $values];
        }

        return $this->redactArray($values);
    }

    /**
     * @param  array<mixed>  $values
     * @return array<mixed>
     */
    private function redactArray(array $values): array
    {
        $out = [];

        foreach ($values as $key => $value) {
            if (is_string($key) && $this->isSensitiveKey($key)) {
                $out[$key] = '***';
                continue;
            }

            $out[$key] = is_array($value) ? $this->redactArray($value) : $value;
        }

        return $out;
    }

    private function isSensitiveKey(string $key): bool
    {
        $lower = strtolower($key);

        foreach (self::SENSITIVE_KEY_NEEDLES as $needle) {
            if (str_contains($lower, $needle)) {
                return true;
            }
        }

        return false;
    }

    // =====================================================================
    //  Labels
    // =====================================================================

    private function appointmentSourceLabel(string $source): string
    {
        $labels = [
            'website' => 'وب‌سایت',
            'staff' => 'پذیرش (ثبت دستی)',
            'phone' => 'تماس تلفنی',
            'api' => 'سرویس بیرونی (API)',
        ];

        return $labels[$source] ?? $source;
    }

    private function appointmentStatusLabel(string $status): string
    {
        $labels = [
            'pending' => 'در انتظار ثبت',
            'awaiting_call' => 'در انتظار تماس پذیرش',
            'confirmed' => 'تأیید شده',
            'checked_in' => 'پذیرش شده',
            'in_progress' => 'در حال تصویربرداری',
            'completed' => 'تکمیل شده',
            'cancelled' => 'لغو شده',
            'no_show' => 'عدم مراجعه',
        ];

        return $labels[$status] ?? $status;
    }

    private function priorityLabel(string $priority): string
    {
        $labels = [
            'normal' => 'عادی',
            'urgent' => 'فوری',
            'emergency' => 'اورژانسی',
        ];

        return $labels[$priority] ?? $priority;
    }

    private function paymentStatusLabel(string $status): string
    {
        $labels = [
            'pending' => 'در انتظار پرداخت',
            'paid' => 'پرداخت شده',
            'failed' => 'ناموفق',
            'cancelled' => 'لغو شده',
            'refunded' => 'مسترد شده',
            'partially_refunded' => 'استرداد جزئی',
        ];

        return $labels[$status] ?? $status;
    }

    private function paymentMethodLabel(string $method): string
    {
        $labels = [
            'gateway' => 'درگاه آنلاین',
            'pos' => 'کارت‌خوان POS',
            'cash' => 'نقدی',
            'card_to_card' => 'کارت‌به‌کارت',
            'other' => 'سایر',
        ];

        return $labels[$method] ?? $method;
    }

    private function paymentTypeLabel(string $type): string
    {
        $labels = [
            'deposit' => 'بیعانه',
            'settlement' => 'تسویه',
            'full' => 'پرداخت کامل',
            'other' => 'سایر',
        ];

        return $labels[$type] ?? $type;
    }

    private function auditActionLabel(string $action): string
    {
        $labels = [
            'staff.login' => 'ورود پرسنل',
            'staff.logout' => 'خروج پرسنل',
            'staff.login_failed' => 'ورود ناموفق پرسنل',
            'staff.login_blocked_inactive' => 'ورود حساب غیرفعال',
            'appointment.created' => 'ثبت نوبت دستی',
            'appointment.phone_call_confirmed' => 'تأیید تماس پذیرش',
            'appointment.status_changed' => 'تغییر وضعیت نوبت',
            'appointment.cancelled' => 'لغو نوبت',
            'appointment.rescheduled' => 'جابه‌جایی زمان نوبت',
            'payment.recorded' => 'ثبت پرداخت',
            'refund.created' => 'ثبت درخواست استرداد',
            'refund.processed' => 'پردازش استرداد',
            'refund.failed' => 'ناموفق شدن استرداد',
            'insurance.toggled' => 'تغییر وضعیت شرکت بیمه',
            'patient.created' => 'ثبت بیمار',
            'patient.updated' => 'ویرایش بیمار',
            'medical_record.created' => 'ثبت پرونده پزشکی',
            'medical_record.file_uploaded' => 'آپلود فایل پرونده',
            'medical_record.file_downloaded' => 'دانلود فایل پرونده',
            'medical_record.published' => 'انتشار نتیجه',
            'medical_record.unpublished' => 'لغو انتشار نتیجه',
            'service.toggled' => 'تغییر وضعیت خدمت',
            'service.updated' => 'ویرایش خدمت',
            'doctor.bookable_toggled' => 'تغییر وضعیت رزرو پزشک',
            'device.toggled' => 'تغییر وضعیت دستگاه',
            'branch.toggled' => 'تغییر وضعیت شعبه',
            'cancellation_policy.toggled' => 'تغییر وضعیت قانون لغو',
            'schedule_exception.created' => 'ثبت استثنای تقویم',
            'schedule_exception.deleted' => 'حذف استثنای تقویم',
            'working_hour.created' => 'ثبت ساعت کاری',
            'working_hour.toggled' => 'تغییر وضعیت ساعت کاری',
            'working_hour.deleted' => 'حذف ساعت کاری',
            'settings.updated' => 'به‌روزرسانی تنظیمات',
            'staff.active_toggled' => 'تغییر وضعیت پرسنل',
            'staff.roles_updated' => 'تغییر نقش‌های پرسنل',
            'blog_post.created' => 'ثبت مطلب بلاگ',
            'blog_post.updated' => 'ویرایش مطلب بلاگ',
            'contact_message.status_updated' => 'تغییر وضعیت پیام تماس',
            'export.initiated' => 'شروع تهیهٔ خروجی اکسل (CSV)',
            'export.downloaded' => 'دریافت خروجی اکسل (CSV)',
            'export.appointments' => 'خروجی اکسل نوبت‌ها',
            'export.payments' => 'خروجی اکسل پرداخت‌ها',
            'export.insurances' => 'خروجی اکسل بیمه‌ها',
            'export.audit_logs' => 'خروجی اکسل لاگ حسابرسی',
        ];

        return $labels[$action] ?? $action;
    }

    private function auditableTypeLabel(string $type): string
    {
        if ($type === '') {
            return '';
        }

        $labels = [
            'Appointment' => 'نوبت',
            'Payment' => 'پرداخت',
            'Refund' => 'استرداد',
            'Patient' => 'بیمار',
            'Service' => 'خدمت',
            'MedicalRecord' => 'پرونده پزشکی',
            'InsuranceCompany' => 'شرکت بیمه',
            'ClinicBranch' => 'شعبه',
            'Device' => 'دستگاه',
            'StaffUser' => 'پرسنل',
            'BlogPost' => 'مطلب بلاگ',
            'ContactMessage' => 'پیام تماس',
        ];

        $basename = class_basename($type);

        return isset($labels[$basename]) ? $labels[$basename] . ' (' . $basename . ')' : $basename;
    }

    // =====================================================================
    //  Small helpers
    // =====================================================================

    private function toman(float|int|string|null $amount, string $currency = 'IRR'): string
    {
        $value = (float) ($amount ?? 0);

        if (strtoupper($currency) === 'IRR') {
            return (string) (int) round($value / 10);
        }

        return (string) (int) round($value);
    }

    private function jalaliDate(mixed $value, string $format = 'Y/m/d'): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        return JalaliDate::toJalaliString($value, $format);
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

        $parsed = JalaliDate::parseInput($value);

        if ($parsed !== null) {
            return $parsed;
        }

        try {
            return Carbon::parse($value);
        } catch (Throwable) {
            return null;
        }
    }

    private function positiveIntOrNull(mixed $value): ?int
    {
        if (is_string($value)) {
            $value = PersianDigits::toLatin(trim($value));
        }

        if (! is_numeric($value)) {
            return null;
        }

        $int = (int) $value;

        return $int > 0 ? $int : null;
    }

    /**
     * @param  array<int, string>  $permissions
     */
    private function authorizeAny(array $permissions): void
    {
        $staff = auth('staff')->user();

        if ($staff !== null && method_exists($staff, 'hasPermission')) {
            foreach ($permissions as $permission) {
                if ($staff->hasPermission($permission)) {
                    return;
                }
            }
        }

        abort(403, 'شما دسترسی لازم برای این بخش را ندارید.');
    }
}
