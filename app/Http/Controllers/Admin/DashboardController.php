<?php

namespace App\Http\Controllers\Admin;

use App\Enums\AppointmentStatus;
use App\Enums\DeviceMaintenanceStatus;
use App\Enums\PaymentStatus;
use App\Enums\RefundStatus;
use App\Http\Controllers\Admin\Concerns\InteractsWithAdminPanel;
use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\DeviceMaintenanceRecord;
use App\Models\MedicalRecord;
use App\Models\Payment;
use App\Models\Refund;
use Carbon\Carbon;
use Illuminate\View\View;

/**
 * Admin dashboard — every number and list is a real query against TABAN tables.
 *
 * Variable contract expected by resources/views/admin/pages/dashboard.blade.php:
 *   $stats['today_appointments'], $stats['checked_in'], $stats['awaiting_call'],
 *   $stats['unpublished_results'], $stats['today_revenue'], $stats['pending_refunds']
 *   $todayAppointments (Appointment collection: patient, service, device)
 *   $deviceAlerts      (DeviceMaintenanceRecord collection: device, title, status)
 * plus the shared layout variables ($activeBranch, $awaitingCallCount).
 */
class DashboardController extends Controller
{
    use InteractsWithAdminPanel;

    public function index(): View
    {
        $todayDate = Carbon::today()->toDateString();

        $todayAppointmentsCount = Appointment::query()
            ->whereDate('starts_at', $todayDate)
            ->where('status', '!=', AppointmentStatus::CANCELLED->value)
            ->count();

        $checkedInToday = Appointment::query()
            ->whereDate('starts_at', $todayDate)
            ->whereNotNull('checked_in_at')
            ->count();

        $awaitingCall = Appointment::query()
            ->where('status', AppointmentStatus::AWAITING_CALL->value)
            ->count();

        $unpublishedResults = MedicalRecord::query()
            ->whereNull('published_at')
            ->count();

        // Financial amounts are stored in IRR (ریال) across TABAN and shown to
        // the clinic in Toman (تومان): IRR / 10. A non-IRR payment (if any is
        // ever recorded) is added as-is so nothing gets divided twice.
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

        $stats = [
            'today_appointments' => $todayAppointmentsCount,
            'checked_in' => $checkedInToday,
            'awaiting_call' => $awaitingCall,
            'unpublished_results' => $unpublishedResults,
            'today_revenue' => $todayRevenueToman,
            'pending_refunds' => $pendingRefunds,
        ];

        $todayAppointments = Appointment::query()
            ->with([
                'patient' => static fn ($query) => $query->withTrashed(),
                'service' => static fn ($query) => $query->withTrashed(),
                'device' => static fn ($query) => $query->withTrashed(),
            ])
            ->whereDate('starts_at', $todayDate)
            ->orderBy('starts_at')
            ->limit(12)
            ->get();

        $deviceAlerts = DeviceMaintenanceRecord::query()
            ->with(['device' => static fn ($query) => $query->withTrashed()])
            ->whereIn('status', [
                DeviceMaintenanceStatus::PLANNED->value,
                DeviceMaintenanceStatus::IN_PROGRESS->value,
            ])
            ->orderBy('starts_at')
            ->limit(5)
            ->get()
            ->filter(static fn (DeviceMaintenanceRecord $record): bool => $record->device !== null)
            ->values();

        return view('admin.pages.dashboard', array_merge([
            'stats' => $stats,
            'todayAppointments' => $todayAppointments,
            'deviceAlerts' => $deviceAlerts,
        ], $this->adminLayoutData()));
    }
}
