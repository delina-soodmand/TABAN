<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\InteractsWithAdminPanel;
use App\Http\Controllers\Controller;
use App\Models\DoctorProfile;
use App\Support\PersianDigits;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Doctor profiles (doctor_profiles + staff_users).
 *
 * Schema note: doctor_profiles has NO "title" column — only specialty,
 * degree, medical_council_code, bio and is_bookable.
 */
class DoctorController extends Controller
{
    use InteractsWithAdminPanel;

    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));

        $query = DoctorProfile::query()
            ->with(['staff_user' => static fn ($q) => $q->withTrashed()])
            ->withCount(['appointments', 'working_hours']);

        if ($search !== '') {
            $like = '%' . PersianDigits::toLatin($search) . '%';

            $query->where(function (EloquentBuilder $q) use ($like): void {
                $q->where('specialty', 'like', $like)
                    ->orWhere('degree', 'like', $like)
                    ->orWhere('medical_council_code', 'like', $like)
                    ->orWhereHas('staff_user', function (EloquentBuilder $sq) use ($like): void {
                        $sq->withTrashed()->where('name', 'like', $like)
                            ->orWhere('phone', 'like', $like);
                    });
            });
        }

        $doctors = $query
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        return view('admin.pages.doctors.index', array_merge([
            'doctors' => $doctors,
            'search' => $search,
        ], $this->adminLayoutData()));
    }

    /**
     * PATCH /admin/doctors/{doctorProfile}/toggle
     * Flips doctor_profiles.is_bookable (whether patients can book this doctor).
     */
    public function toggle(Request $request, DoctorProfile $doctorProfile): RedirectResponse
    {
        $old = (bool) $doctorProfile->is_bookable;
        $doctorProfile->is_bookable = ! $old;
        $doctorProfile->save();

        $this->writeAuditLog(
            $request,
            'doctor.bookable_toggled',
            $doctorProfile,
            null,
            ['is_bookable' => $old],
            ['doctor_profile_id' => (int) $doctorProfile->id, 'is_bookable' => (bool) $doctorProfile->is_bookable],
        );

        return back()->with('success', $doctorProfile->is_bookable
            ? 'پزشک قابل رزرو شد.'
            : 'رزرو این پزشک غیرفعال شد.');
    }
}
