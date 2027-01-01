<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\InteractsWithAdminPanel;
use App\Http\Controllers\Controller;
use App\Models\ClinicBranch;
use App\Support\PersianDigits;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Clinic branches (clinic_branches). Full CRUD + toggle is_active.
 *
 * Schema notes (verified against the real migration):
 *   - clinic_branches.code is unique (string 255).
 *   - clinic_branches.phone is string(20), nullable; input is normalized with
 *     App\Support\PersianDigits (Persian/Arabic digits → Latin digits, spaces/
 *     dashes removed, +98 / 0098 / 98 prefixes → leading 0) before saving.
 *   - clinic_branches has NO soft deletes: destroy() is refused when the branch
 *     still has appointments, devices or working_hours rows.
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
     * POST /admin/branches
     */
    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);

        $branch = ClinicBranch::query()->create($data);

        $this->writeAuditLog(
            $request,
            'branch.created',
            $branch,
            null,
            [],
            $this->branchSnapshot($branch),
        );

        return redirect()
            ->route('admin.branches.index')
            ->with('success', 'شعبهٔ «' . $branch->name . '» ثبت شد.');
    }

    /**
     * PATCH /admin/branches/{branch}
     */
    public function update(Request $request, ClinicBranch $branch): RedirectResponse
    {
        $data = $this->validated($request, $branch);

        $old = $this->branchSnapshot($branch);

        $branch->name = $data['name'];
        $branch->code = $data['code'];
        $branch->phone = $data['phone'];
        $branch->address = $data['address'];
        $branch->is_active = (bool) $data['is_active'];
        $branch->save();

        $this->writeAuditLog(
            $request,
            'branch.updated',
            $branch,
            null,
            $old,
            $this->branchSnapshot($branch),
        );

        return back()->with('success', 'شعبهٔ «' . $branch->name . '» به‌روزرسانی شد.');
    }

    /**
     * DELETE /admin/branches/{branch}
     *
     * Refused when the branch is still referenced by appointments, devices or
     * working hours — staff are told to disable it instead.
     */
    public function destroy(Request $request, ClinicBranch $branch): RedirectResponse
    {
        $appointmentsCount = $branch->appointments()->count();
        $devicesCount = $branch->devices()->count();
        $workingHoursCount = $branch->working_hours()->count();

        if ($appointmentsCount > 0 || $devicesCount > 0 || $workingHoursCount > 0) {
            $parts = [];

            if ($appointmentsCount > 0) {
                $parts[] = $appointmentsCount . ' نوبت';
            }

            if ($devicesCount > 0) {
                $parts[] = $devicesCount . ' دستگاه';
            }

            if ($workingHoursCount > 0) {
                $parts[] = $workingHoursCount . ' بازهٔ ساعات کاری';
            }

            return back()->with('error',
                'شعبهٔ «' . $branch->name . '» به ' . implode('، ', $parts) . ' متصل است و قابل حذف نیست. '
                . 'به‌جای حذف، آن را غیرفعال کنید تا در نوبت‌دهی جدید استفاده نشود.'
            );
        }

        $snapshot = $this->branchSnapshot($branch);

        $branch->delete();

        $this->writeAuditLog(
            $request,
            'branch.deleted',
            $branch,
            null,
            $snapshot,
            [],
        );

        return back()->with('success', 'شعبهٔ «' . $branch->name . '» حذف شد.');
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

    /**
     * @return array{name: string, code: string, phone: string|null, address: string|null, is_active: bool|string|int}
     */
    private function validated(Request $request, ?ClinicBranch $branch = null): array
    {
        $phoneRaw = $request->input('phone');
        $phone = is_string($phoneRaw) ? trim(PersianDigits::normalizeLandline($phoneRaw)) : '';

        $data = [
            'name' => trim((string) $request->input('name', '')),
            'code' => trim(PersianDigits::toLatin((string) $request->input('code', ''))),
            'phone' => $phone !== '' ? $phone : null,
            'address' => trim((string) $request->input('address', '')) ?: null,
            'is_active' => $request->input('is_active', '1'),
        ];

        $codeUnique = Rule::unique('clinic_branches', 'code');

        if ($branch !== null) {
            $codeUnique->ignore($branch->id);
        }

        return Validator::make($data, [
            'name' => ['required', 'string', 'max:255'],
            'code' => ['required', 'string', 'max:100', 'regex:/^[\p{L}\p{N}\-_]+$/u', $codeUnique],
            'phone' => ['nullable', 'string', 'max:20', 'regex:/^[0-9]+$/'],
            'address' => ['nullable', 'string', 'max:2000'],
            'is_active' => ['required', 'boolean'],
        ], [
            'name.required' => 'نام شعبه را وارد کنید.',
            'name.max' => 'نام شعبه حداکثر ۲۵۵ کاراکتر است.',
            'code.required' => 'کد شعبه را وارد کنید.',
            'code.max' => 'کد شعبه حداکثر ۱۰۰ کاراکتر است.',
            'code.regex' => 'کد شعبه فقط می‌تواند شامل حروف، اعداد، خط تیره و زیرخط باشد.',
            'code.unique' => 'این کد شعبه قبلاً برای شعبهٔ دیگری ثبت شده است (کد شعبه باید یکتا باشد).',
            'phone.max' => 'شماره تلفن حداکثر ۲۰ رقم است.',
            'phone.regex' => 'شماره تلفن فقط می‌تواند شامل رقم باشد؛ مثلاً ۰۱۱۳۳۰۳۲۵۱۰ یا ۰۹۱۲۱۲۳۴۵۶۷.',
            'address.max' => 'نشانی حداکثر ۲۰۰۰ کاراکتر است.',
            'is_active.required' => 'وضعیت فعال بودن شعبه ارسال نشده است.',
            'is_active.boolean' => 'وضعیت فعال بودن شعبه معتبر نیست.',
        ])->validate();
    }

    /**
     * @return array<string, int|string|bool|null>
     */
    private function branchSnapshot(ClinicBranch $branch): array
    {
        return [
            'branch_id' => (int) $branch->id,
            'name' => $branch->name,
            'code' => $branch->code,
            'phone' => $branch->phone,
            'address' => $branch->address,
            'is_active' => (bool) $branch->is_active,
        ];
    }
}
