<?php

namespace App\Http\Controllers\Patient;

use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\MedicalRecord;
use App\Models\Patient;
use App\Services\Booking\AppointmentPresenter;
use App\Services\Booking\SlotAvailability;
use App\Support\ClinicSettings;
use App\Support\JalaliDate;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * Patient dashboard: next appointment, awaiting_call request, latest published
 * records and the online-booking discount percentage.
 *
 * View contract (resources/views/patient/dashboard.blade.php):
 *   $patient, $nextAppointment, $awaitingCallAppointment, $latestRecords,
 *   $unreadRecordsCount, $onlineDiscountPercent (+ $upcomingCount for the nav badge)
 */
class DashboardController extends Controller
{
    public function __construct(
        private readonly AppointmentPresenter $presenter,
        private readonly SlotAvailability $availability,
    ) {
    }

    public function index(Request $request): View
    {
        /** @var Patient $patient */
        $patient = Auth::guard('patient')->user();

        $activeQuery = Appointment::query()
            ->where('patient_id', $patient->id)
            ->whereIn('status', ['pending', 'awaiting_call', 'confirmed', 'checked_in', 'in_progress'])
            ->where('ends_at', '>=', now()->subMinutes(30))
            ->where(function (Builder $q): void {
                $q->where('status', '!=', 'pending')
                    ->orWhereNull('hold_expires_at')
                    ->orWhere('hold_expires_at', '>', now());
            });

        $upcomingCount = (clone $activeQuery)->count();

        $next = (clone $activeQuery)
            ->with(['service' => static fn ($q) => $q->withTrashed(), 'clinic_branch', 'doctor_profile.staff_user', 'cancellation_policy', 'device'])
            ->orderBy('starts_at')
            ->first();

        $awaitingCall = Appointment::query()
            ->where('patient_id', $patient->id)
            ->where('status', 'awaiting_call')
            ->where('ends_at', '>=', now()->subMinutes(30))
            ->with(['service' => static fn ($q) => $q->withTrashed(), 'clinic_branch', 'cancellation_policy'])
            ->orderBy('starts_at')
            ->first();

        $nextAppointment = $next !== null ? $this->presenter->forDashboard($next) : null;
        $awaitingCallAppointment = $awaitingCall !== null ? $this->presenter->forAwaitingCall($awaitingCall) : null;

        $publishedQuery = MedicalRecord::query()
            ->where('patient_id', $patient->id)
            ->where('is_visible_to_patient', true)
            ->whereNotNull('published_at');

        $latestRecords = (clone $publishedQuery)
            ->withCount('medical_record_files')
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->limit(3)
            ->get()
            ->map(function (MedicalRecord $record): object {
                return (object) [
                    'id' => $record->id,
                    'title' => $record->title,
                    'recorded_at_label' => JalaliDate::label($record->published_at ?? $record->recorded_at, 'j F Y'),
                    'status' => 'published',
                    'files_count' => (int) ($record->medical_record_files_count ?? 0),
                ];
            });

        // The schema has no per-record "read" flag; records published in the
        // last 7 days are counted as "new" for the sidebar/quick-access badge.
        $unreadRecordsCount = (clone $publishedQuery)
            ->where('published_at', '>=', now()->subDays(7))
            ->count();

        $showPrices = ClinicSettings::showServicePrices();
        $depositOnly = ClinicSettings::isDepositOnly();
        $allowCancellation = ClinicSettings::allowPatientCancellation();
        $onlineDiscountPercent = ($showPrices && ! $depositOnly)
            ? (int) round($this->availability->onlineDiscountPercent(null))
            : 0;

        return view('patient.dashboard', [
            'patient' => $patient,
            'nextAppointment' => $nextAppointment,
            'awaitingCallAppointment' => $awaitingCallAppointment,
            'latestRecords' => $latestRecords,
            'unreadRecordsCount' => $unreadRecordsCount,
            'onlineDiscountPercent' => $onlineDiscountPercent,
            'upcomingCount' => $upcomingCount,
            'showPrices' => $showPrices,
            'depositOnly' => $depositOnly,
            'allowCancellation' => $allowCancellation,
        ]);
    }
}
