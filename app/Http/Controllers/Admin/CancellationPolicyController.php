<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\InteractsWithAdminPanel;
use App\Http\Controllers\Controller;
use App\Models\CancellationPolicy;
use App\Support\PersianDigits;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Cancellation policies (cancellation_policies). Full CRUD + toggle is_active.
 *
 * Schema notes (verified against the real migration):
 *   - refund_type enum: full, percentage, fixed, none (default full).
 *   - refund_value decimal(14,2): a percent (0..100) for "percentage" and an IRR
 *     (Rial) amount for "fixed"; 0 for "full" and "none".
 *   - The admin form accepts the fixed amount in Toman (refund_value_toman) and
 *     converts it (* 10) to Rials before saving. For "percentage" it reads
 *     refund_value directly (0..100).
 *   - appointments.cancellation_policy_id is nullOnDelete, but destroy() is
 *     still refused while any appointment references the policy so history keeps
 *     pointing at the real rule.
 */
class CancellationPolicyController extends Controller
{
    use InteractsWithAdminPanel;

    /** @var array<int, string> */
    private const REFUND_TYPES = ['full', 'percentage', 'fixed', 'none'];

    public function index(): View
    {
        $policies = CancellationPolicy::query()
            ->withCount('appointments')
            ->orderBy('id')
            ->get();

        return view('admin.pages.cancellation-policies.index', array_merge([
            'policies' => $policies,
            'refundTypeLabels' => $this->refundTypeLabels(),
        ], $this->adminLayoutData()));
    }

    /**
     * POST /admin/cancellation-policies
     */
    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);

        $policy = CancellationPolicy::query()->create($data);

        $this->writeAuditLog(
            $request,
            'cancellation_policy.created',
            $policy,
            null,
            [],
            $this->policySnapshot($policy),
        );

        return redirect()
            ->route('admin.cancellation-policies.index')
            ->with('success', 'قانون لغو «' . $policy->name . '» ثبت شد.');
    }

    /**
     * PATCH /admin/cancellation-policies/{cancellationPolicy}
     */
    public function update(Request $request, CancellationPolicy $cancellationPolicy): RedirectResponse
    {
        $data = $this->validated($request, $cancellationPolicy);

        $old = $this->policySnapshot($cancellationPolicy);

        $cancellationPolicy->name = $data['name'];
        $cancellationPolicy->free_cancellation_before_hours = $data['free_cancellation_before_hours'];
        $cancellationPolicy->refund_type = $data['refund_type'];
        $cancellationPolicy->refund_value = $data['refund_value'];
        $cancellationPolicy->is_active = (bool) $data['is_active'];
        $cancellationPolicy->save();

        $this->writeAuditLog(
            $request,
            'cancellation_policy.updated',
            $cancellationPolicy,
            null,
            $old,
            $this->policySnapshot($cancellationPolicy),
        );

        return back()->with('success', 'قانون لغو «' . $cancellationPolicy->name . '» به‌روزرسانی شد.');
    }

    /**
     * DELETE /admin/cancellation-policies/{cancellationPolicy}
     *
     * Refused while any appointment references the policy — staff are told to
     * disable it instead.
     */
    public function destroy(Request $request, CancellationPolicy $cancellationPolicy): RedirectResponse
    {
        $appointmentsCount = $cancellationPolicy->appointments()->count();

        if ($appointmentsCount > 0) {
            return back()->with('error',
                'قانون لغو «' . $cancellationPolicy->name . '» به ' . $appointmentsCount . ' نوبت متصل است و قابل حذف نیست. '
                . 'به‌جای حذف، آن را غیرفعال کنید تا برای نوبت‌های جدید انتخاب نشود.'
            );
        }

        $snapshot = $this->policySnapshot($cancellationPolicy);

        $cancellationPolicy->delete();

        $this->writeAuditLog(
            $request,
            'cancellation_policy.deleted',
            $cancellationPolicy,
            null,
            $snapshot,
            [],
        );

        return back()->with('success', 'قانون لغو «' . $cancellationPolicy->name . '» حذف شد.');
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

    /**
     * @return array{name: string, free_cancellation_before_hours: int, refund_type: string, refund_value: float, is_active: bool|string|int}
     */
    private function validated(Request $request, ?CancellationPolicy $policy = null): array
    {
        $refundType = trim(PersianDigits::toLatin((string) $request->input('refund_type', 'full')));

        $hoursRaw = trim(PersianDigits::toLatin((string) $request->input('free_cancellation_before_hours', '24')));
        $hoursRaw = str_replace([',', '٬', ' '], '', $hoursRaw);

        $percentRaw = trim(PersianDigits::toLatin((string) $request->input('refund_value', '')));
        $percentRaw = str_replace([',', '٬', ' '], '', $percentRaw);

        $fixedRaw = trim(PersianDigits::toLatin((string) $request->input('refund_value_toman', '')));
        $fixedRaw = str_replace([',', '٬', ' '], '', $fixedRaw);

        $data = [
            'name' => trim((string) $request->input('name', '')),
            'free_cancellation_before_hours' => $hoursRaw,
            'refund_type' => $refundType,
            'refund_value' => $percentRaw !== '' ? $percentRaw : null,
            'refund_value_toman' => $fixedRaw !== '' ? $fixedRaw : null,
            'is_active' => $request->input('is_active', '1'),
        ];

        $rules = [
            'name' => ['required', 'string', 'max:255'],
            'free_cancellation_before_hours' => ['required', 'integer', 'min:0', 'max:8760'],
            'refund_type' => ['required', 'string', Rule::in(self::REFUND_TYPES)],
            'is_active' => ['required', 'boolean'],
            'refund_value' => ['nullable', 'numeric'],
            'refund_value_toman' => ['nullable', 'numeric'],
        ];

        if ($refundType === 'percentage') {
            $rules['refund_value'] = ['required', 'numeric', 'min:0', 'max:100'];
        } elseif ($refundType === 'fixed') {
            $rules['refund_value_toman'] = ['required', 'numeric', 'min:0', 'max:100000000000'];
        }

        $validated = Validator::make($data, $rules, [
            'name.required' => 'نام قانون لغو را وارد کنید.',
            'name.max' => 'نام قانون لغو حداکثر ۲۵۵ کاراکتر است.',
            'free_cancellation_before_hours.required' => 'مهلت لغو رایگان (ساعت) را وارد کنید.',
            'free_cancellation_before_hours.integer' => 'مهلت لغو رایگان باید عدد صحیح (ساعت) باشد.',
            'free_cancellation_before_hours.min' => 'مهلت لغو رایگان نمی‌تواند منفی باشد.',
            'free_cancellation_before_hours.max' => 'مهلت لغو رایگان حداکثر ۸۷۶۰ ساعت (یک سال) است.',
            'refund_type.required' => 'نوع بازگشت وجه را انتخاب کنید.',
            'refund_type.in' => 'نوع بازگشت وجه باید یکی از full / percentage / fixed / none باشد.',
            'refund_value.required' => 'برای «بازگشت درصدی»، درصد بازگشت وجه را وارد کنید (۰ تا ۱۰۰).',
            'refund_value.numeric' => 'درصد بازگشت وجه باید عدد باشد.',
            'refund_value.min' => 'درصد بازگشت وجه نمی‌تواند منفی باشد.',
            'refund_value.max' => 'درصد بازگشت وجه حداکثر ۱۰۰ است.',
            'refund_value_toman.required' => 'برای «بازگشت مبلغ ثابت»، مبلغ بازگشت (تومان) را وارد کنید.',
            'refund_value_toman.numeric' => 'مبلغ بازگشت ثابت باید عدد باشد (به تومان).',
            'refund_value_toman.min' => 'مبلغ بازگشت ثابت نمی‌تواند منفی باشد.',
            'refund_value_toman.max' => 'مبلغ بازگشت ثابت بیش از حد مجاز است.',
            'is_active.required' => 'وضعیت فعال بودن قانون ارسال نشده است.',
            'is_active.boolean' => 'وضعیت فعال بودن قانون معتبر نیست.',
        ])->validate();

        if ($refundType === 'percentage') {
            $refundValue = round((float) $validated['refund_value'], 2);
        } elseif ($refundType === 'fixed') {
            // Toman (admin input) → Rials (DB column refund_value).
            $refundValue = round(((float) $validated['refund_value_toman']) * 10, 2);
        } else {
            // full / none carry no numeric value.
            $refundValue = 0.0;
        }

        return [
            'name' => (string) $validated['name'],
            'free_cancellation_before_hours' => (int) $validated['free_cancellation_before_hours'],
            'refund_type' => (string) $validated['refund_type'],
            'refund_value' => $refundValue,
            'is_active' => $validated['is_active'],
        ];
    }

    /**
     * @return array<string, string>
     */
    private function refundTypeLabels(): array
    {
        return [
            'full' => 'بازگشت کامل مبلغ',
            'percentage' => 'بازگشت درصدی',
            'fixed' => 'بازگشت مبلغ ثابت',
            'none' => 'بدون بازگشت وجه',
        ];
    }

    /**
     * @return array<string, int|float|string|bool|null>
     */
    private function policySnapshot(CancellationPolicy $policy): array
    {
        return [
            'cancellation_policy_id' => (int) $policy->id,
            'name' => $policy->name,
            'free_cancellation_before_hours' => (int) $policy->free_cancellation_before_hours,
            'refund_type' => $policy->refund_type,
            'refund_value' => (float) $policy->refund_value,
            'is_active' => (bool) $policy->is_active,
        ];
    }
}
