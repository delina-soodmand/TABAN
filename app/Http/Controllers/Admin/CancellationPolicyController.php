<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\InteractsWithAdminPanel;
use App\Http\Controllers\Controller;
use App\Models\CancellationPolicy;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Cancellation policies (cancellation_policies). Read + toggle is_active.
 *
 * refund_type enum: full, percentage, fixed, none.
 * refund_value is an IRR amount for "fixed" and a percent for "percentage".
 */
class CancellationPolicyController extends Controller
{
    use InteractsWithAdminPanel;

    public function index(): View
    {
        $policies = CancellationPolicy::query()
            ->withCount('appointments')
            ->orderBy('id')
            ->get();

        return view('admin.pages.cancellation-policies.index', array_merge([
            'policies' => $policies,
            'refundTypeLabels' => [
                'full' => 'بازگشت کامل مبلغ',
                'percentage' => 'بازگشت درصدی',
                'fixed' => 'بازگشت مبلغ ثابت',
                'none' => 'بدون بازگشت وجه',
            ],
        ], $this->adminLayoutData()));
    }

    /**
     * PATCH /admin/cancellation-policies/{cancellationPolicy}/toggle
     */
    public function toggle(Request $request, CancellationPolicy $cancellationPolicy): RedirectResponse
    {
        $old = (bool) $cancellationPolicy->is_active;
        $cancellationPolicy->is_active = ! $old;
        $cancellationPolicy->save();

        $this->writeAuditLog(
            $request,
            'cancellation_policy.toggled',
            $cancellationPolicy,
            null,
            ['is_active' => $old],
            ['cancellation_policy_id' => (int) $cancellationPolicy->id, 'is_active' => (bool) $cancellationPolicy->is_active],
        );

        return back()->with('success', $cancellationPolicy->is_active
            ? 'قانون لغو «' . $cancellationPolicy->name . '» فعال شد.'
            : 'قانون لغو «' . $cancellationPolicy->name . '» غیرفعال شد.');
    }
}
