<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\InteractsWithAdminPanel;
use App\Http\Controllers\Controller;
use App\Models\ClinicBranch;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Clinic branches (clinic_branches). Read + toggle is_active.
 */
class BranchController extends Controller
{
    use InteractsWithAdminPanel;

    public function index(): View
    {
        $branches = ClinicBranch::query()
            ->withCount(['devices', 'appointments', 'working_hours', 'schedule_exceptions'])
            ->orderBy('id')
            ->get();

        return view('admin.pages.branches.index', array_merge([
            'branches' => $branches,
        ], $this->adminLayoutData()));
    }

    /**
     * PATCH /admin/branches/{branch}/toggle
     */
    public function toggle(Request $request, ClinicBranch $branch): RedirectResponse
    {
        $old = (bool) $branch->is_active;
        $branch->is_active = ! $old;
        $branch->save();

        $this->writeAuditLog(
            $request,
            'branch.toggled',
            $branch,
            null,
            ['is_active' => $old],
            ['branch_id' => (int) $branch->id, 'code' => $branch->code, 'is_active' => (bool) $branch->is_active],
        );

        return back()->with('success', $branch->is_active
            ? 'شعبه «' . $branch->name . '» فعال شد.'
            : 'شعبه «' . $branch->name . '» غیرفعال شد.');
    }
}
