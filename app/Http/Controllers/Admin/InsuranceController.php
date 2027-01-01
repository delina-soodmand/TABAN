<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\InteractsWithAdminPanel;
use App\Http\Controllers\Controller;
use App\Models\InsuranceCompany;
use App\Support\PersianDigits;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Insurance companies (insurance_companies). Full CRUD + toggle is_active.
 *
 * Schema notes (verified against the real migration):
 *   - insurance_companies.code is nullable + unique (multiple NULLs are allowed).
 *   - insurance_companies.phone is string(20), nullable; input is normalized with
 *     App\Support\PersianDigits (Persian/Arabic digits → Latin, spaces/dashes
 *     removed, +98 / 0098 / 98 prefixes → leading 0) before saving.
 *   - patient_insurances.insurance_company_id is restrictOnDelete, so destroy()
 *     is refused when any patient_insurances row references the company.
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
     * POST /admin/insurances
     */
    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);

        $company = InsuranceCompany::query()->create($data);

        $this->writeAuditLog(
            $request,
            'insurance.created',
            $company,
            null,
            [],
            $this->companySnapshot($company),
        );

        return redirect()
            ->route('admin.insurances.index')
            ->with('success', 'شرکت بیمهٔ «' . $company->name . '» ثبت شد.');
    }

    /**
     * PATCH /admin/insurances/{insuranceCompany}
     */
    public function update(Request $request, InsuranceCompany $insuranceCompany): RedirectResponse
    {
        $data = $this->validated($request, $insuranceCompany);

        $old = $this->companySnapshot($insuranceCompany);

        $insuranceCompany->name = $data['name'];
        $insuranceCompany->code = $data['code'];
        $insuranceCompany->phone = $data['phone'];
        $insuranceCompany->is_active = (bool) $data['is_active'];
        $insuranceCompany->save();

        $this->writeAuditLog(
            $request,
            'insurance.updated',
            $insuranceCompany,
            null,
            $old,
            $this->companySnapshot($insuranceCompany),
        );

        return back()->with('success', 'شرکت بیمهٔ «' . $insuranceCompany->name . '» به‌روزرسانی شد.');
    }

    /**
     * DELETE /admin/insurances/{insuranceCompany}
     *
     * Refused when any patient_insurances row references the company — staff are
     * told to disable it instead.
     */
    public function destroy(Request $request, InsuranceCompany $insuranceCompany): RedirectResponse
    {
        $patientInsurancesCount = $insuranceCompany->patient_insurances()->count();

        if ($patientInsurancesCount > 0) {
            return back()->with('error',
                'شرکت بیمهٔ «' . $insuranceCompany->name . '» به ' . $patientInsurancesCount . ' بیمه‌نامهٔ بیمار متصل است و قابل حذف نیست. '
                . 'به‌جای حذف، آن را غیرفعال کنید تا برای بیماران جدید قابل انتخاب نباشد.'
            );
        }

        $snapshot = $this->companySnapshot($insuranceCompany);

        $insuranceCompany->delete();

        $this->writeAuditLog(
            $request,
            'insurance.deleted',
            $insuranceCompany,
            null,
            $snapshot,
            [],
        );

        return back()->with('success', 'شرکت بیمهٔ «' . $insuranceCompany->name . '» حذف شد.');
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

    /**
     * @return array{name: string, code: string|null, phone: string|null, is_active: bool|string|int}
     */
    private function validated(Request $request, ?InsuranceCompany $company = null): array
    {
        $code = trim(PersianDigits::toLatin((string) $request->input('code', '')));

        $phoneRaw = $request->input('phone');
        $phone = is_string($phoneRaw) ? trim(PersianDigits::normalizePhone($phoneRaw)) : '';

        $data = [
            'name' => trim((string) $request->input('name', '')),
            'code' => $code !== '' ? $code : null,
            'phone' => $phone !== '' ? $phone : null,
            'is_active' => $request->input('is_active', '1'),
        ];

        $codeUnique = Rule::unique('insurance_companies', 'code');

        if ($company !== null) {
            $codeUnique->ignore($company->id);
        }

        return Validator::make($data, [
            'name' => ['required', 'string', 'max:255'],
            'code' => ['nullable', 'string', 'max:100', 'regex:/^[\p{L}\p{N}\-_]+$/u', $codeUnique],
            'phone' => ['nullable', 'string', 'max:20', 'regex:/^[0-9]+$/'],
            'is_active' => ['required', 'boolean'],
        ], [
            'name.required' => 'نام شرکت بیمه را وارد کنید.',
            'name.max' => 'نام شرکت بیمه حداکثر ۲۵۵ کاراکتر است.',
            'code.max' => 'کد شرکت بیمه حداکثر ۱۰۰ کاراکتر است.',
            'code.regex' => 'کد شرکت بیمه فقط می‌تواند شامل حروف، اعداد، خط تیره و زیرخط باشد.',
            'code.unique' => 'این کد قبلاً برای شرکت بیمهٔ دیگری ثبت شده است.',
            'phone.max' => 'شماره تلفن حداکثر ۲۰ رقم است.',
            'phone.regex' => 'شماره تلفن فقط می‌تواند شامل رقم باشد؛ مثلاً ۰۲۱۸۸۸۸۸۸۸۸ یا ۰۹۱۲۱۲۳۴۵۶۷.',
            'is_active.required' => 'وضعیت فعال بودن بیمه ارسال نشده است.',
            'is_active.boolean' => 'وضعیت فعال بودن بیمه معتبر نیست.',
        ])->validate();
    }

    /**
     * @return array<string, int|string|bool|null>
     */
    private function companySnapshot(InsuranceCompany $company): array
    {
        return [
            'insurance_company_id' => (int) $company->id,
            'name' => $company->name,
            'code' => $company->code,
            'phone' => $company->phone,
            'is_active' => (bool) $company->is_active,
        ];
    }
}
