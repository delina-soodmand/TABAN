<?php

namespace App\Http\Controllers\Admin;

use App\Enums\AppointmentStatus;
use App\Enums\PaymentStatus;
use App\Enums\RefundStatus;
use App\Http\Controllers\Admin\Concerns\InteractsWithAdminPanel;
use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\ClinicBranch;
use App\Models\Payment;
use App\Models\Refund;
use App\Support\JalaliDate;
use App\Support\PersianDigits;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Throwable;

/**
 * Financial & operational reports — every number is a real SQL aggregate over
 * appointments / payments / refunds / services / clinic_branches / insurance tables.
 *
 * Filters (GET):
 *   date_from_jalali / date_from   start date (Jalali 1405/10/11 or Gregorian 2027-01-01)
 *   date_to_jalali   / date_to     end date (inclusive)
 *   clinic_branch_id               optional branch filter
 *
 * Defaults to the last 30 days (today - 29 days .. today). The range is capped
 * to 367 days to keep the daily trend query and the inline SVG chart light.
 *
 * Money rules:
 *   - payments.amount / refunds.amount / appointments.*_snapshot are stored in IRR.
 *   - Net revenue (Toman) = collected payments (paid | partially_refunded | refunded)
 *     minus PROCESSED refunds. A payment that was fully refunded keeps a refunds row
 *     with status=processed, so it nets to zero instead of being double counted.
 */
class ReportController extends Controller
{
    use InteractsWithAdminPanel;

    /** Payments that actually collected money (refunds are subtracted separately). */
    private const COLLECTED_PAYMENT_STATUSES = [
        PaymentStatus::PAID->value,
        PaymentStatus::PARTIALLY_REFUNDED->value,
        PaymentStatus::REFUNDED->value,
    ];

    /** Hard cap on the selected range (days) to keep aggregates/charts light. */
    private const MAX_RANGE_DAYS = 367;

    /**
     * GET /admin/reports
     */
    public function index(Request $request): View
    {
        $branchId = $this->positiveIntOrNull($request->query('clinic_branch_id'));

        if ($branchId !== null && ! ClinicBranch::query()->whereKey($branchId)->exists()) {
            $branchId = null;
        }

        [$dateFrom, $dateFromQueryJalali] = $this->resolveFilterDate($request, 'date_from');
        [$dateTo, $dateToQueryJalali] = $this->resolveFilterDate($request, 'date_to');

        $today = Carbon::today();

        if ($dateFrom === null && $dateTo === null) {
            $dateTo = $today->copy();
            $dateFrom = $today->copy()->subDays(29);
        } elseif ($dateFrom === null) {
            $dateFrom = $dateTo->copy()->subDays(29);
        } elseif ($dateTo === null) {
            $dateTo = $dateFrom->greaterThan($today) ? $dateFrom->copy() : $today->copy();
        }

        if ($dateFrom->greaterThan($dateTo)) {
            [$dateFrom, $dateTo] = [$dateTo, $dateFrom];
        }

        if ($dateFrom->diffInDays($dateTo) > self::MAX_RANGE_DAYS) {
            $dateFrom = $dateTo->copy()->subDays(self::MAX_RANGE_DAYS);
        }

        $dateFrom = $dateFrom->copy()->startOfDay();
        $dateTo = $dateTo->copy()->startOfDay();

        $fromDate = $dateFrom->toDateString();
        $toDate = $dateTo->toDateString();
        $rangeDays = (int) $dateFrom->diffInDays($dateTo) + 1;

        // -----------------------------------------------------------------
        // 1) Revenue: collected payments minus processed refunds (Toman)
        // -----------------------------------------------------------------

        $paymentMoneyExpr = "CASE WHEN payments.currency = 'IRR' THEN payments.amount / 10 ELSE payments.amount END";

        $paymentsQuery = fn () => Payment::query()
            ->join('appointments', 'appointments.id', '=', 'payments.appointment_id')
            ->whereIn('payments.status', self::COLLECTED_PAYMENT_STATUSES)
            ->whereBetween(DB::raw('DATE(COALESCE(payments.paid_at, payments.created_at))'), [$fromDate, $toDate])
            ->when($branchId !== null, fn ($q) => $q->where('appointments.clinic_branch_id', $branchId));

        $grossRow = $paymentsQuery()
            ->selectRaw("COUNT(*) as payments_count, SUM({$paymentMoneyExpr}) as total_toman")
            ->first();

        $grossToman = (float) ($grossRow->total_toman ?? 0);
        $paymentsCount = (int) ($grossRow->payments_count ?? 0);

        $refundsQuery = fn () => Refund::query()
            ->join('payments', 'payments.id', '=', 'refunds.payment_id')
            ->join('appointments', 'appointments.id', '=', 'payments.appointment_id')
            ->where('refunds.status', RefundStatus::PROCESSED->value)
            ->whereBetween(DB::raw('DATE(COALESCE(refunds.processed_at, refunds.updated_at, refunds.created_at))'), [$fromDate, $toDate])
            ->when($branchId !== null, fn ($q) => $q->where('appointments.clinic_branch_id', $branchId));

        $refundRow = $refundsQuery()
            ->selectRaw("COUNT(*) as refunds_count, SUM(CASE WHEN payments.currency = 'IRR' THEN refunds.amount / 10 ELSE refunds.amount END) as total_toman")
            ->first();

        $refundsToman = (float) ($refundRow->total_toman ?? 0);
        $refundsCount = (int) ($refundRow->refunds_count ?? 0);

        $netRevenueToman = $grossToman - $refundsToman;

        // -----------------------------------------------------------------
        // 2) Appointments: totals, statuses, booking source, discount given
        // -----------------------------------------------------------------

        $appointmentsBase = fn () => Appointment::query()
            ->whereBetween(DB::raw('DATE(appointments.starts_at)'), [$fromDate, $toDate])
            ->when($branchId !== null, fn ($q) => $q->where('appointments.clinic_branch_id', $branchId));

        $apptAgg = $appointmentsBase()->selectRaw("
            COUNT(*) as total,
            SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed,
            SUM(CASE WHEN status = 'cancelled' THEN 1 ELSE 0 END) as cancelled,
            SUM(CASE WHEN status = 'no_show' THEN 1 ELSE 0 END) as no_show,
            SUM(CASE WHEN booking_source = 'website' THEN 1 ELSE 0 END) as online_count,
            SUM(CASE WHEN booking_source IN ('staff', 'phone') THEN 1 ELSE 0 END) as walkin_count,
            SUM(CASE WHEN booking_source NOT IN ('website', 'staff', 'phone') THEN 1 ELSE 0 END) as other_source_count,
            SUM(CASE WHEN status <> 'cancelled' THEN (CASE WHEN currency = 'IRR' THEN discount_amount / 10 ELSE discount_amount END) ELSE 0 END) as discount_toman
        ")->first();

        $totalAppointments = (int) ($apptAgg->total ?? 0);
        $completedAppointments = (int) ($apptAgg->completed ?? 0);
        $cancelledAppointments = (int) ($apptAgg->cancelled ?? 0);
        $noShowAppointments = (int) ($apptAgg->no_show ?? 0);
        $onlineCount = (int) ($apptAgg->online_count ?? 0);
        $walkinCount = (int) ($apptAgg->walkin_count ?? 0);
        $otherSourceCount = (int) ($apptAgg->other_source_count ?? 0);
        $discountToman = (float) ($apptAgg->discount_toman ?? 0);

        $shareOfTotal = static function (int $part) use ($totalAppointments): float {
            return $totalAppointments > 0 ? round($part / $totalAppointments * 100, 1) : 0.0;
        };

        $sourceBreakdown = [
            [
                'key' => 'website',
                'label' => 'رزرو آنلاین (وب‌سایت)',
                'count' => $onlineCount,
                'share' => $shareOfTotal($onlineCount),
                'class' => 'is-accent',
            ],
            [
                'key' => 'walkin',
                'label' => 'حضوری / تلفنی (پذیرش)',
                'count' => $walkinCount,
                'share' => $shareOfTotal($walkinCount),
                'class' => 'is-info',
            ],
            [
                'key' => 'other',
                'label' => 'سایر (API / سرویس بیرونی)',
                'count' => $otherSourceCount,
                'share' => $shareOfTotal($otherSourceCount),
                'class' => 'is-neutral',
            ],
        ];

        $kpis = [
            'net_revenue_toman' => $netRevenueToman,
            'gross_payments_toman' => $grossToman,
            'refunds_toman' => $refundsToman,
            'payments_count' => $paymentsCount,
            'refunds_count' => $refundsCount,
            'appointments_total' => $totalAppointments,
            'appointments_completed' => $completedAppointments,
            'appointments_cancelled' => $cancelledAppointments,
            'appointments_no_show' => $noShowAppointments,
            'online_count' => $onlineCount,
            'walkin_count' => $walkinCount,
            'other_source_count' => $otherSourceCount,
            'online_share' => $shareOfTotal($onlineCount),
            'walkin_share' => $shareOfTotal($walkinCount),
            'cancel_rate' => $shareOfTotal($cancelledAppointments),
            'no_show_rate' => $shareOfTotal($noShowAppointments),
            'discount_toman' => $discountToman,
            'range_days' => $rangeDays,
        ];

        // -----------------------------------------------------------------
        // 3) Daily revenue trend (bucketed to <= ~60 points for the SVG chart)
        // -----------------------------------------------------------------

        $bucketSize = $rangeDays > 62 ? (int) ceil($rangeDays / 60) : 1;

        $paymentByDay = [];
        foreach ($paymentsQuery()
            ->selectRaw("DATE(COALESCE(payments.paid_at, payments.created_at)) as d, SUM({$paymentMoneyExpr}) as total")
            ->groupBy(DB::raw('DATE(COALESCE(payments.paid_at, payments.created_at))'))
            ->get() as $row) {
            $paymentByDay[(string) $row->d] = (float) ($row->total ?? 0);
        }

        $refundByDay = [];
        foreach ($refundsQuery()
            ->selectRaw("DATE(COALESCE(refunds.processed_at, refunds.updated_at, refunds.created_at)) as d, SUM(CASE WHEN payments.currency = 'IRR' THEN refunds.amount / 10 ELSE refunds.amount END) as total")
            ->groupBy(DB::raw('DATE(COALESCE(refunds.processed_at, refunds.updated_at, refunds.created_at))'))
            ->get() as $row) {
            $refundByDay[(string) $row->d] = (float) ($row->total ?? 0);
        }

        $appointmentsByDay = [];
        foreach ($appointmentsBase()
            ->selectRaw('DATE(appointments.starts_at) as d, COUNT(*) as total')
            ->groupBy(DB::raw('DATE(appointments.starts_at)'))
            ->get() as $row) {
            $appointmentsByDay[(string) $row->d] = (int) ($row->total ?? 0);
        }

        $bucketCount = (int) ceil($rangeDays / $bucketSize);
        $buckets = [];

        for ($i = 0; $i < $bucketCount; $i++) {
            $bucketStart = $dateFrom->copy()->addDays($i * $bucketSize);
            $bucketEnd = $bucketStart->copy()->addDays($bucketSize - 1);

            if ($bucketEnd->greaterThan($dateTo)) {
                $bucketEnd = $dateTo->copy();
            }

            $buckets[$i] = [
                'label' => JalaliDate::toJalaliString($bucketStart, 'Y/m/d'),
                'label_end' => JalaliDate::toJalaliString($bucketEnd, 'Y/m/d'),
                'date' => $bucketStart->toDateString(),
                'date_end' => $bucketEnd->toDateString(),
                'revenue' => 0.0,
                'appointments' => 0,
            ];
        }

        for ($offset = 0; $offset < $rangeDays; $offset++) {
            $day = $dateFrom->copy()->addDays($offset);
            $key = $day->toDateString();
            $index = intdiv($offset, $bucketSize);

            if (! isset($buckets[$index])) {
                continue;
            }

            $buckets[$index]['revenue'] += ($paymentByDay[$key] ?? 0.0) - ($refundByDay[$key] ?? 0.0);
            $buckets[$index]['appointments'] += $appointmentsByDay[$key] ?? 0;
        }

        $points = array_values($buckets);

        $maxBucketRevenue = 0.0;
        $peakBucket = null;
        $trendTotal = 0.0;

        foreach ($points as $point) {
            $trendTotal += (float) $point['revenue'];

            if ($peakBucket === null || (float) $point['revenue'] > (float) $peakBucket['revenue']) {
                $peakBucket = $point;
            }

            if ((float) $point['revenue'] > $maxBucketRevenue) {
                $maxBucketRevenue = (float) $point['revenue'];
            }
        }

        $trend = [
            'points' => $points,
            'max' => $maxBucketRevenue,
            'total' => $trendTotal,
            'bucket_days' => $bucketSize,
            'peak' => $peakBucket,
            'average_daily' => $rangeDays > 0 ? $trendTotal / $rangeDays : 0.0,
        ];

        // -----------------------------------------------------------------
        // 4) Branch comparison
        // -----------------------------------------------------------------

        $branches = ClinicBranch::query()->orderBy('id')->get(['id', 'name', 'code', 'is_active']);

        $branchAppointmentMap = [];
        foreach (Appointment::query()
            ->whereBetween(DB::raw('DATE(appointments.starts_at)'), [$fromDate, $toDate])
            ->when($branchId !== null, fn ($q) => $q->where('appointments.clinic_branch_id', $branchId))
            ->groupBy('appointments.clinic_branch_id')
            ->selectRaw("appointments.clinic_branch_id as branch_id, COUNT(*) as total, SUM(CASE WHEN appointments.status = 'completed' THEN 1 ELSE 0 END) as completed, SUM(CASE WHEN appointments.status = 'cancelled' THEN 1 ELSE 0 END) as cancelled, SUM(CASE WHEN appointments.status = 'no_show' THEN 1 ELSE 0 END) as no_show")
            ->get() as $row) {
            $branchAppointmentMap[(int) ($row->branch_id ?? 0)] = [
                'total' => (int) ($row->total ?? 0),
                'completed' => (int) ($row->completed ?? 0),
                'cancelled' => (int) ($row->cancelled ?? 0),
                'no_show' => (int) ($row->no_show ?? 0),
            ];
        }

        $branchPaymentMap = [];
        foreach ($paymentsQuery()
            ->groupBy('appointments.clinic_branch_id')
            ->selectRaw("appointments.clinic_branch_id as branch_id, SUM({$paymentMoneyExpr}) as total_toman")
            ->get() as $row) {
            $branchPaymentMap[(int) ($row->branch_id ?? 0)] = (float) ($row->total_toman ?? 0);
        }

        $branchRefundMap = [];
        foreach ($refundsQuery()
            ->groupBy('appointments.clinic_branch_id')
            ->selectRaw("appointments.clinic_branch_id as branch_id, SUM(CASE WHEN payments.currency = 'IRR' THEN refunds.amount / 10 ELSE refunds.amount END) as total_toman")
            ->get() as $row) {
            $branchRefundMap[(int) ($row->branch_id ?? 0)] = (float) ($row->total_toman ?? 0);
        }

        $branchRows = [];
        $knownBranchIds = [];

        foreach ($branches as $branch) {
            $id = (int) $branch->id;
            $knownBranchIds[$id] = true;

            if ($branchId !== null && $id !== $branchId) {
                continue;
            }

            $branchRows[] = $this->makeBranchRow(
                $id,
                (string) $branch->name,
                $branchAppointmentMap[$id] ?? [],
                $branchPaymentMap[$id] ?? 0.0,
                $branchRefundMap[$id] ?? 0.0,
            );
        }

        // Branches that have data but are no longer in clinic_branches (removed rows).
        $extraBranchIds = array_unique(array_merge(
            array_keys($branchAppointmentMap),
            array_keys($branchPaymentMap),
            array_keys($branchRefundMap),
        ));

        foreach ($extraBranchIds as $id) {
            $id = (int) $id;

            if ($id === 0 || isset($knownBranchIds[$id])) {
                continue;
            }

            if ($branchId !== null && $id !== $branchId) {
                continue;
            }

            $branchRows[] = $this->makeBranchRow(
                $id,
                'شعبهٔ حذف‌شده #' . $id,
                $branchAppointmentMap[$id] ?? [],
                $branchPaymentMap[$id] ?? 0.0,
                $branchRefundMap[$id] ?? 0.0,
            );
        }

        // Appointments/payments with clinic_branch_id = NULL.
        if ($branchId === null && (isset($branchAppointmentMap[0]) || isset($branchPaymentMap[0]) || isset($branchRefundMap[0]))) {
            $branchRows[] = $this->makeBranchRow(
                0,
                'بدون شعبه / عمومی',
                $branchAppointmentMap[0] ?? [],
                $branchPaymentMap[0] ?? 0.0,
                $branchRefundMap[0] ?? 0.0,
            );
        }

        // -----------------------------------------------------------------
        // 5) Top services (by appointments count, with real paid revenue)
        // -----------------------------------------------------------------

        $servicePaymentMap = [];
        foreach ($paymentsQuery()
            ->groupBy('appointments.service_id')
            ->selectRaw("appointments.service_id as service_id, SUM({$paymentMoneyExpr}) as total_toman")
            ->get() as $row) {
            $servicePaymentMap[(int) ($row->service_id ?? 0)] = (float) ($row->total_toman ?? 0);
        }

        $serviceRefundMap = [];
        foreach ($refundsQuery()
            ->groupBy('appointments.service_id')
            ->selectRaw("appointments.service_id as service_id, SUM(CASE WHEN payments.currency = 'IRR' THEN refunds.amount / 10 ELSE refunds.amount END) as total_toman")
            ->get() as $row) {
            $serviceRefundMap[(int) ($row->service_id ?? 0)] = (float) ($row->total_toman ?? 0);
        }

        $topServices = [];

        foreach (Appointment::query()
            ->join('services', 'services.id', '=', 'appointments.service_id')
            ->whereBetween(DB::raw('DATE(appointments.starts_at)'), [$fromDate, $toDate])
            ->when($branchId !== null, fn ($q) => $q->where('appointments.clinic_branch_id', $branchId))
            ->groupBy('appointments.service_id', 'services.name')
            ->selectRaw("appointments.service_id as service_id, services.name as service_name, COUNT(*) as appointments_count, SUM(CASE WHEN appointments.status = 'completed' THEN 1 ELSE 0 END) as completed_count, SUM(CASE WHEN appointments.status = 'cancelled' THEN 1 ELSE 0 END) as cancelled_count")
            ->orderByDesc('appointments_count')
            ->limit(10)
            ->get() as $row) {
            $serviceId = (int) ($row->service_id ?? 0);
            $count = (int) ($row->appointments_count ?? 0);
            $revenue = ($servicePaymentMap[$serviceId] ?? 0.0) - ($serviceRefundMap[$serviceId] ?? 0.0);

            $topServices[] = [
                'service_id' => $serviceId,
                'name' => (string) ($row->service_name ?? '—'),
                'appointments_count' => $count,
                'completed_count' => (int) ($row->completed_count ?? 0),
                'cancelled_count' => (int) ($row->cancelled_count ?? 0),
                'revenue_toman' => $revenue,
                'share' => $shareOfTotal($count),
            ];
        }

        // -----------------------------------------------------------------
        // 6) Insurance share vs patient share
        // -----------------------------------------------------------------

        $insuranceAgg = Appointment::query()
            ->whereBetween(DB::raw('DATE(appointments.starts_at)'), [$fromDate, $toDate])
            ->when($branchId !== null, fn ($q) => $q->where('appointments.clinic_branch_id', $branchId))
            ->where('appointments.status', '!=', AppointmentStatus::CANCELLED->value)
            ->selectRaw("
                COUNT(*) as total,
                SUM(CASE WHEN appointments.patient_insurance_id IS NOT NULL THEN 1 ELSE 0 END) as insured_count,
                SUM(CASE WHEN appointments.patient_insurance_id IS NULL THEN 1 ELSE 0 END) as uninsured_count,
                SUM(CASE WHEN appointments.currency = 'IRR' THEN appointments.final_price_snapshot / 10 ELSE appointments.final_price_snapshot END) as final_toman,
                SUM(CASE WHEN appointments.currency = 'IRR' THEN appointments.insurance_share_amount / 10 ELSE appointments.insurance_share_amount END) as insurance_toman
            ")
            ->first();

        $insuranceFinalToman = (float) ($insuranceAgg->final_toman ?? 0);
        $insuranceShareToman = max(0.0, (float) ($insuranceAgg->insurance_toman ?? 0));
        $patientShareToman = max(0.0, $insuranceFinalToman - $insuranceShareToman);
        $insuranceSharePct = $insuranceFinalToman > 0 ? round($insuranceShareToman / $insuranceFinalToman * 100, 1) : 0.0;
        $patientSharePct = $insuranceFinalToman > 0 ? round($patientShareToman / $insuranceFinalToman * 100, 1) : 0.0;

        $insuranceCompanies = [];

        foreach (Appointment::query()
            ->leftJoin('patient_insurances', 'patient_insurances.id', '=', 'appointments.patient_insurance_id')
            ->leftJoin('insurance_companies', 'insurance_companies.id', '=', 'patient_insurances.insurance_company_id')
            ->whereBetween(DB::raw('DATE(appointments.starts_at)'), [$fromDate, $toDate])
            ->when($branchId !== null, fn ($q) => $q->where('appointments.clinic_branch_id', $branchId))
            ->where('appointments.status', '!=', AppointmentStatus::CANCELLED->value)
            ->groupBy('insurance_companies.id', 'insurance_companies.name')
            ->selectRaw("insurance_companies.id as company_id, insurance_companies.name as company_name, COUNT(*) as appointments_count, SUM(CASE WHEN appointments.currency = 'IRR' THEN appointments.final_price_snapshot / 10 ELSE appointments.final_price_snapshot END) as final_toman, SUM(CASE WHEN appointments.currency = 'IRR' THEN appointments.insurance_share_amount / 10 ELSE appointments.insurance_share_amount END) as insurance_toman")
            ->orderByDesc('appointments_count')
            ->limit(10)
            ->get() as $row) {
            $finalToman = (float) ($row->final_toman ?? 0);
            $insToman = max(0.0, (float) ($row->insurance_toman ?? 0));
            $patToman = max(0.0, $finalToman - $insToman);

            $insuranceCompanies[] = [
                'company_id' => $row->company_id !== null ? (int) $row->company_id : null,
                'name' => $row->company_name !== null ? (string) $row->company_name : 'بدون بیمه',
                'appointments_count' => (int) ($row->appointments_count ?? 0),
                'insurance_toman' => $insToman,
                'patient_toman' => $patToman,
                'total_toman' => $finalToman,
                'share' => $insuranceFinalToman > 0 ? round($finalToman / $insuranceFinalToman * 100, 1) : 0.0,
            ];
        }

        $insurance = [
            'appointments_count' => (int) ($insuranceAgg->total ?? 0),
            'insured_count' => (int) ($insuranceAgg->insured_count ?? 0),
            'uninsured_count' => (int) ($insuranceAgg->uninsured_count ?? 0),
            'total_toman' => $insuranceFinalToman,
            'insurance_toman' => $insuranceShareToman,
            'patient_toman' => $patientShareToman,
            'insurance_share_pct' => $insuranceSharePct,
            'patient_share_pct' => $patientSharePct,
            'companies' => $insuranceCompanies,
        ];

        // -----------------------------------------------------------------
        // 7) Filters, quick ranges & CSV export query
        // -----------------------------------------------------------------

        $dateFromJalali = $dateFromQueryJalali !== ''
            ? $dateFromQueryJalali
            : JalaliDate::toJalaliString($dateFrom, 'Y/m/d');

        $dateToJalali = $dateToQueryJalali !== ''
            ? $dateToQueryJalali
            : JalaliDate::toJalaliString($dateTo, 'Y/m/d');

        $exportQuery = array_filter([
            'date_from' => $fromDate,
            'date_to' => $toDate,
            'branch_id' => $branchId,
            'clinic_branch_id' => $branchId,
        ], static fn ($value) => $value !== null && $value !== '');

        $quickRanges = $this->quickRanges($today, $fromDate, $toDate);

        return view('admin.pages.reports.index', array_merge([
            'dateFrom' => $dateFrom,
            'dateTo' => $dateTo,
            'dateFromJalali' => $dateFromJalali,
            'dateToJalali' => $dateToJalali,
            'rangeDays' => $rangeDays,
            'branchId' => $branchId,
            'branches' => $branches,
            'kpis' => $kpis,
            'sourceBreakdown' => $sourceBreakdown,
            'trend' => $trend,
            'branchRows' => $branchRows,
            'topServices' => $topServices,
            'insurance' => $insurance,
            'exportQuery' => $exportQuery,
            'quickRanges' => $quickRanges,
        ], $this->adminLayoutData()));
    }

    // ---------------------------------------------------------------------
    // Helpers
    // ---------------------------------------------------------------------

    /**
     * @param  array<string, int>  $appointmentStats
     * @return array<string, mixed>
     */
    private function makeBranchRow(int $branchId, string $name, array $appointmentStats, float $paidToman, float $refundToman): array
    {
        $total = (int) ($appointmentStats['total'] ?? 0);
        $completed = (int) ($appointmentStats['completed'] ?? 0);
        $cancelled = (int) ($appointmentStats['cancelled'] ?? 0);
        $noShow = (int) ($appointmentStats['no_show'] ?? 0);
        $revenue = $paidToman - $refundToman;

        return [
            'branch_id' => $branchId,
            'name' => $name,
            'appointments_count' => $total,
            'completed_count' => $completed,
            'cancelled_count' => $cancelled,
            'no_show_count' => $noShow,
            'revenue_toman' => $revenue,
            'completion_rate' => $total > 0 ? round($completed / $total * 100, 1) : 0.0,
            'cancel_rate' => $total > 0 ? round(($cancelled + $noShow) / $total * 100, 1) : 0.0,
        ];
    }

    /**
     * Preset date ranges (last 7/30/90 days + current Jalali month) for the filter pills.
     *
     * @return array<int, array<string, mixed>>
     */
    private function quickRanges(Carbon $today, string $activeFrom, string $activeTo): array
    {
        $ranges = [];

        $presets = [
            ['label' => '۷ روز اخیر', 'days' => 7],
            ['label' => '۳۰ روز اخیر', 'days' => 30],
            ['label' => '۹۰ روز اخیر', 'days' => 90],
        ];

        foreach ($presets as $preset) {
            $from = $today->copy()->subDays($preset['days'] - 1);
            $to = $today->copy();

            $ranges[] = [
                'label' => $preset['label'],
                'from' => $from->toDateString(),
                'to' => $to->toDateString(),
                'from_jalali' => JalaliDate::toJalaliString($from, 'Y/m/d'),
                'to_jalali' => JalaliDate::toJalaliString($to, 'Y/m/d'),
                'active' => $activeFrom === $from->toDateString() && $activeTo === $to->toDateString(),
            ];
        }

        try {
            [$jy, $jm] = JalaliDate::gregorianToJalali((int) $today->format('Y'), (int) $today->format('n'), (int) $today->format('j'));
            [$gy, $gm, $gd] = JalaliDate::jalaliToGregorian($jy, $jm, 1);
            $monthStart = Carbon::create($gy, $gm, $gd, 0, 0, 0, (string) config('app.timezone', 'UTC'))->startOfDay();

            [$nextJy, $nextJm] = $jm === 12 ? [$jy + 1, 1] : [$jy, $jm + 1];
            [$ngy, $ngm, $ngd] = JalaliDate::jalaliToGregorian($nextJy, $nextJm, 1);
            $nextMonthStart = Carbon::create($ngy, $ngm, $ngd, 0, 0, 0, (string) config('app.timezone', 'UTC'))->startOfDay();
            $monthEnd = $nextMonthStart->copy()->subDay();

            if ($monthEnd->greaterThan($today)) {
                $monthEnd = $today->copy();
            }

            if ($monthStart->lessThanOrEqualTo($today)) {
                $ranges[] = [
                    'label' => 'ماه جاری شمسی',
                    'from' => $monthStart->toDateString(),
                    'to' => $monthEnd->toDateString(),
                    'from_jalali' => JalaliDate::toJalaliString($monthStart, 'Y/m/d'),
                    'to_jalali' => JalaliDate::toJalaliString($monthEnd, 'Y/m/d'),
                    'active' => $activeFrom === $monthStart->toDateString() && $activeTo === $monthEnd->toDateString(),
                ];
            }
        } catch (Throwable) {
            // Jalali conversion is best-effort for the quick-range pill only.
        }

        return $ranges;
    }

    /**
     * Resolve a Jalali/Gregorian date filter (visible "{base}_jalali" + hidden "{base}").
     *
     * @return array{0: Carbon|null, 1: string} [parsed date, raw Jalali text for the input]
     */
    private function resolveFilterDate(Request $request, string $base): array
    {
        $jalaliRaw = $request->query($base . '_jalali');
        $hiddenRaw = $request->query($base);

        $jalaliInput = is_string($jalaliRaw) ? trim(PersianDigits::toLatin($jalaliRaw)) : '';
        $hiddenInput = is_string($hiddenRaw) ? trim(PersianDigits::toLatin($hiddenRaw)) : '';

        $parsed = null;

        if ($jalaliInput !== '') {
            $parsed = JalaliDate::parseInput($jalaliInput);
        }

        if ($parsed === null && $hiddenInput !== '') {
            $parsed = JalaliDate::parseInput($hiddenInput);
        }

        return [$parsed, $jalaliInput];
    }

    private function positiveIntOrNull(mixed $value): ?int
    {
        if (! is_numeric($value)) {
            return null;
        }

        $int = (int) $value;

        return $int > 0 ? $int : null;
    }
}
