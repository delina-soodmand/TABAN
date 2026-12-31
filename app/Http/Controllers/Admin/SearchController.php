<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\InteractsWithAdminPanel;
use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\MedicalRecord;
use App\Models\Patient;
use App\Support\PersianDigits;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Global topbar search (GET /admin/search?q=...).
 *
 * Each entity is searched only when the signed-in staff member has the
 * matching view permission:
 *   patients         -> patients.view
 *   appointments     -> appointments.view
 *   medical records  -> imaging_results.view
 * The route itself requires at least one of the three permissions.
 * Each section returns at most 10 rows.
 */
class SearchController extends Controller
{
    use InteractsWithAdminPanel;

    private const PER_ENTITY_LIMIT = 10;

    public function index(Request $request): View
    {
        $staff = auth('staff')->user();

        $canPatients = $staff !== null && method_exists($staff, 'hasPermission') && $staff->hasPermission('patients.view');
        $canAppointments = $staff !== null && method_exists($staff, 'hasPermission') && $staff->hasPermission('appointments.view');
        $canRecords = $staff !== null && method_exists($staff, 'hasPermission') && $staff->hasPermission('imaging_results.view');

        if (! $canPatients && ! $canAppointments && ! $canRecords) {
            abort(403, 'شما دسترسی لازم برای جستجو در این بخش‌ها را ندارید.');
        }

        $search = trim((string) $request->query('q', ''));
        $terms = $this->searchTerms($search);

        $patients = collect();
        $appointments = collect();
        $records = collect();

        if ($terms !== []) {
            if ($canPatients) {
                $patients = Patient::query()
                    ->where(function (EloquentBuilder $query) use ($terms): void {
                        foreach ($terms as $term) {
                            $like = '%' . $term . '%';

                            $query->where(function (EloquentBuilder $inner) use ($like): void {
                                $inner->where('first_name', 'like', $like)
                                    ->orWhere('last_name', 'like', $like)
                                    ->orWhere('phone', 'like', $like)
                                    ->orWhere('national_code', 'like', $like)
                                    ->orWhere('patient_code', 'like', $like);
                            });
                        }
                    })
                    ->orderByDesc('id')
                    ->limit(self::PER_ENTITY_LIMIT)
                    ->get();
            }

            if ($canAppointments) {
                $appointments = Appointment::query()
                    ->with([
                        'patient' => static fn ($q) => $q->withTrashed(),
                        'service' => static fn ($q) => $q->withTrashed(),
                    ])
                    ->where(function (EloquentBuilder $query) use ($terms): void {
                        foreach ($terms as $term) {
                            $like = '%' . $term . '%';

                            $query->where(function (EloquentBuilder $inner) use ($like): void {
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
                    })
                    ->orderByDesc('starts_at')
                    ->orderByDesc('id')
                    ->limit(self::PER_ENTITY_LIMIT)
                    ->get();
            }

            if ($canRecords) {
                $records = MedicalRecord::query()
                    ->with([
                        'patient' => static fn ($q) => $q->withTrashed(),
                    ])
                    ->withCount('medical_record_files')
                    ->where(function (EloquentBuilder $query) use ($terms): void {
                        foreach ($terms as $term) {
                            $like = '%' . $term . '%';

                            $query->where(function (EloquentBuilder $inner) use ($like): void {
                                $inner->where('title', 'like', $like)
                                    ->orWhere('record_type', 'like', $like)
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
                    })
                    ->orderByDesc('id')
                    ->limit(self::PER_ENTITY_LIMIT)
                    ->get();
            }
        }

        return view('admin.pages.search.results', array_merge([
            'search' => $search,
            'patients' => $patients,
            'appointments' => $appointments,
            'records' => $records,
            'canPatients' => $canPatients,
            'canAppointments' => $canAppointments,
            'canRecords' => $canRecords,
            'limit' => self::PER_ENTITY_LIMIT,
        ], $this->adminLayoutData()));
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
}
