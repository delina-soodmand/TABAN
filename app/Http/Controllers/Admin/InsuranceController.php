<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\InteractsWithAdminPanel;
use App\Http\Controllers\Controller;
use App\Models\InsuranceCompany;
use App\Support\PersianDigits;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Insurance companies (insurance_companies). Read + toggle is_active.
 */
class InsuranceController extends Controller
{
    use InteractsWithAdminPanel;

    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));

        $query = InsuranceCompany::query()->withCount('patient_insurances');

        if ($search !== '') {
            $like = '%' . PersianDigits::toLatin($search) . '%';

            $query->where(function (EloquentBuilder $q) use ($like): void {
                $q->where('name', 'like', $like)
                    ->orWhere('code', 'like', $like)
                    ->orWhere('phone', 'like', $like);
            });
        }

        $companies = $query
            ->orderBy('name')
            ->paginate(20)
            ->withQueryString();

        $activeCount = InsuranceCompany::query()->where('is_active', true)->count();
        $totalCount = InsuranceCompany::query()->count();

        return view('admin.pages.insurances.index', array_merge([
            'companies' => $companies,
            'search' => $search,
            'activeCount' => $activeCount,
            'totalCount' => $totalCount,
        ], $this->adminLayoutData()));
    }

    /**
     * PATCH /admin/insurances/{insuranceCompany}/toggle
     */
    public function toggle(Request $request, InsuranceCompany $insuranceCompany): RedirectResponse
    {
        $old = (bool) $insuranceCompany->is_active;
        $insuranceCompany->is_active = ! $old;
        $insuranceCompany->save();

        $this->writeAuditLog(
            $request,
            'insurance.toggled',
            $insuranceCompany,
            null,
            ['is_active' => $old],
            ['insurance_company_id' => (int) $insuranceCompany->id, 'is_active' => (bool) $insuranceCompany->is_active],
        );

        return back()->with('success', $insuranceCompany->is_active
            ? 'بیمه «' . $insuranceCompany->name . '» فعال شد.'
            : 'بیمه «' . $insuranceCompany->name . '» غیرفعال شد.');
    }
}
