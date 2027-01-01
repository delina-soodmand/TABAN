<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\InteractsWithAdminPanel;
use App\Http\Controllers\Controller;
use App\Models\Discount;
use App\Models\DiscountRedemption;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Support\JalaliDate;
use App\Support\PersianDigits;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Discounts (discounts + discount_redemptions) CRUD for the TABAN admin panel.
 *
 * Table: discounts (migration 2026_01_02_000003_create_discounts_and_coupons_tables)
 *   name, code (nullable unique), applies_to enum (online_booking|coupon|loyalty|service|all),
 *   discount_type enum (percentage|fixed), value, max_discount_amount, min_order_amount,
 *   service_category_id, service_id, usage_limit, per_patient_limit, starts_at, ends_at, is_active.
 *
 * Money rules (same as PaymentController / DashboardController):
 *   - discounts.value (when fixed), max_discount_amount and min_order_amount are stored
 *     in IRR (Rials); the admin form takes Toman and the controller multiplies by 10.
 *   - Lists/summaries show Toman via Money helpers.
 *
 * Dates:
 *   - starts_at / ends_at are picked with the offline Jalali picker
 *     (starts_at_jalali + hidden starts_at, ends_at_jalali + hidden ends_at);
 *     Jalali (1405/10/11) and Gregorian (2027-01-01) inputs are both accepted.
 *   - starts_at is stored at 00:00:00 and ends_at at 23:59:59 so "تا تاریخ" is inclusive.
 *
 * Deletion:
 *   - discount_redemptions.discount_id is restrictOnDelete: a discount that has ever been
 *     redeemed can NOT be deleted. The controller returns a clear Persian flash message
 *     and points the user to disabling it instead (toggleActive).
 *
 * Every mutation writes an audit_logs row through writeAuditLog().
 */
class DiscountController extends Controller
{
    use InteractsWithAdminPanel;

    /** @var array<int, string> */
    private const APPLIES_TO = ['online_booking', 'coupon', 'loyalty', 'service', 'all'];

    /** @var array<int, string> */
    private const DISCOUNT_TYPES = ['percentage', 'fixed'];

    /** @var array<int, string> */
    private const STATUS_FILTERS = ['active', 'inactive', 'upcoming', 'expired'];

    /**
     * GET /admin/discounts
     */
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));
        $status = trim((string) $request->query('status', ''));
        $appliesTo = trim((string) $request->query('applies_to', ''));

        if (! in_array($status, self::STATUS_FILTERS, true)) {
            $status = '';
        }

        if (! in_array($appliesTo, self::APPLIES_TO, true)) {
            $appliesTo = '';
        }

        $now = Carbon::now();

        $activeWindow = function (EloquentBuilder $q) use ($now): void {
            $q->where('is_active', true)
                ->where(function (EloquentBuilder $sub) use ($now): void {
                    $sub->whereNull('starts_at')->orWhere('starts_at', '<=', $now);
                })
                ->where(function (EloquentBuilder $sub) use ($now): void {
                    $sub->whereNull('ends_at')->orWhere('ends_at', '>=', $now);
                });
        };

        $query = Discount::query();

        if ($appliesTo !== '') {
            $query->where('applies_to', $appliesTo);
        }

        if ($search !== '') {
            $like = '%' . PersianDigits::toLatin($search) . '%';

            $query->where(function (EloquentBuilder $q) use ($like): void {
                $q->where('name', 'like', $like)
                    ->orWhere('code', 'like', $like);
            });
        }

        switch ($status) {
            case 'active':
                $query->where($activeWindow);
                break;
            case 'inactive':
                $query->where('is_active', false);
                break;
            case 'upcoming':
                $query->whereNotNull('starts_at')->where('starts_at', '>', $now);
                break;
            case 'expired':
                $query->whereNotNull('ends_at')->where('ends_at', '<', $now);
                break;
        }

        $discounts = $query
            ->with([
                'service_category:id,name',
                'service' => static fn ($q) => $q->withTrashed()->select(['id', 'name', 'code']),
            ])
            ->withCount('redemptions')
            ->withSum('redemptions as redeemed_amount_rial', 'discount_amount')
            ->orderByDesc('is_active')
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        $kpis = [
            'total' => Discount::query()->count(),
            'active' => Discount::query()->where($activeWindow)->count(),
            'redemptions' => DiscountRedemption::query()->count(),
            'discount_given_rial' => (float) DiscountRedemption::query()->sum('discount_amount'),
        ];

        return view('admin.pages.discounts.index', array_merge([
            'discounts' => $discounts,
            'search' => $search,
            'status' => $status,
            'appliesTo' => $appliesTo,
            'kpis' => $kpis,
            'appliesToLabels' => $this->appliesToLabels(),
            'discountTypeLabels' => $this->discountTypeLabels(),
        ], $this->adminLayoutData()));
    }

    /**
     * GET /admin/discounts/create
     */
    public function create(): View
    {
        $discount = new Discount([
            'applies_to' => 'online_booking',
            'discount_type' => 'percentage',
            'is_active' => true,
        ]);

        return view('admin.pages.discounts.create', array_merge([
            'discount' => $discount,
            'categories' => ServiceCategory::query()->orderBy('name')->get(['id', 'name']),
            'services' => Service::query()->orderBy('name')->get(['id', 'service_category_id', 'name', 'code']),
            'appliesToLabels' => $this->appliesToLabels(),
            'discountTypeLabels' => $this->discountTypeLabels(),
        ], $this->adminLayoutData()));
    }

    /**
     * POST /admin/discounts
     */
    public function store(Request $request): RedirectResponse
    {
        $attributes = $this->validatedAttributes($request);

        $discount = Discount::query()->create($attributes);

        $this->writeAuditLog(
            $request,
            'discount.created',
            $discount,
            null,
            [],
            $this->auditSnapshot($discount),
        );

        return redirect()
            ->route('admin.discounts.index')
            ->with('success', 'تخفیف «' . $discount->name . '» با موفقیت ثبت شد.');
    }

    /**
     * GET /admin/discounts/{discount}
     */
    public function show(Discount $discount): View
    {
        $discount->load([
            'service_category',
            'service' => static fn ($q) => $q->withTrashed(),
        ]);

        $redemptions = $discount->redemptions()
            ->with([
                'patient' => static fn ($q) => $q->withTrashed()->select(['id', 'first_name', 'last_name', 'phone', 'deleted_at']),
                'appointment' => static fn ($q) => $q->select(['id', 'booking_code', 'patient_id', 'service_id', 'starts_at', 'status']),
            ])
            ->orderByDesc('redeemed_at')
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        $summary = [
            'redemptions_count' => $discount->redemptions()->count(),
            'redemptions_total_rial' => (float) $discount->redemptions()->sum('discount_amount'),
            'redemptions_patients_count' => (int) $discount->redemptions()->distinct()->count('patient_id'),
        ];

        return view('admin.pages.discounts.show', array_merge([
            'discount' => $discount,
            'redemptions' => $redemptions,
            'summary' => $summary,
            'appliesToLabels' => $this->appliesToLabels(),
            'discountTypeLabels' => $this->discountTypeLabels(),
        ], $this->adminLayoutData()));
    }

    /**
     * GET /admin/discounts/{discount}/edit
     */
    public function edit(Discount $discount): View
    {
        $services = Service::query()->orderBy('name')->get(['id', 'service_category_id', 'name', 'code']);

        if ($discount->service_id !== null) {
            $currentService = Service::withTrashed()->find($discount->service_id);

            if ($currentService !== null && ! $services->contains('id', $currentService->id)) {
                $services = $services->prepend($currentService);
            }
        }

        return view('admin.pages.discounts.edit', array_merge([
            'discount' => $discount,
            'categories' => ServiceCategory::query()->orderBy('name')->get(['id', 'name']),
            'services' => $services,
            'appliesToLabels' => $this->appliesToLabels(),
            'discountTypeLabels' => $this->discountTypeLabels(),
        ], $this->adminLayoutData()));
    }

    /**
     * PUT /admin/discounts/{discount}
     */
    public function update(Request $request, Discount $discount): RedirectResponse
    {
        $old = $this->auditSnapshot($discount);
        $attributes = $this->validatedAttributes($request, $discount);

        $discount->fill($attributes);
        $discount->save();

        $this->writeAuditLog(
            $request,
            'discount.updated',
            $discount,
            null,
            $old,
            $this->auditSnapshot($discount),
        );

        return redirect()
            ->route('admin.discounts.show', $discount)
            ->with('success', 'تخفیف «' . $discount->name . '» به‌روزرسانی شد.');
    }

    /**
     * PATCH /admin/discounts/{discount}/toggle-active
     */
    public function toggleActive(Request $request, Discount $discount): RedirectResponse
    {
        $oldState = (bool) $discount->is_active;
        $newState = ! $oldState;

        $discount->is_active = $newState;
        $discount->save();

        $this->writeAuditLog(
            $request,
            'discount.toggled',
            $discount,
            null,
            ['is_active' => $oldState],
            [
                'discount_id' => (int) $discount->id,
                'name' => (string) $discount->name,
                'is_active' => $newState,
            ],
        );

        return back()->with('success', $newState
            ? 'تخفیف «' . $discount->name . '» فعال شد.'
            : 'تخفیف «' . $discount->name . '» غیرفعال شد؛ سابقهٔ آن در فهرست باقی می‌ماند.');
    }

    /**
     * DELETE /admin/discounts/{discount}
     *
     * A discount with at least one discount_redemptions row is never deleted
     * (the FK is restrictOnDelete); the user is guided to toggleActive() instead.
     */
    public function destroy(Request $request, Discount $discount): RedirectResponse
    {
        $redemptionsCount = $discount->redemptions()->count();

        if ($redemptionsCount > 0) {
            return redirect()
                ->route('admin.discounts.show', $discount)
                ->with('error', 'این تخفیف ' . PersianDigits::toPersian(number_format($redemptionsCount)) . ' بار استفاده شده است و برای حفظ سوابق مالی و حسابرسی قابل حذف نیست؛ به‌جای حذف، آن را غیرفعال کنید.');
        }

        $snapshot = $this->auditSnapshot($discount);
        $discountName = (string) $discount->name;

        try {
            $discount->delete();
        } catch (QueryException) {
            return redirect()
                ->route('admin.discounts.show', $discount)
                ->with('error', 'این تخفیف سابقهٔ استفاده یا وابستگی ثبت‌شده دارد و قابل حذف نیست؛ به‌جای حذف، آن را غیرفعال کنید.');
        }

        $this->writeAuditLog($request, 'discount.deleted', $discount, null, $snapshot, []);

        return redirect()
            ->route('admin.discounts.index')
            ->with('success', 'تخفیف «' . $discountName . '» حذف شد.');
    }

    // ---------------------------------------------------------------------
    // Validation & normalization
    // ---------------------------------------------------------------------

    /**
     * Normalises the request and returns the validated attributes map
     * (dates as Carbon, fixed amounts converted from Toman to Rial).
     *
     * @return array<string, mixed>
     */
    private function validatedAttributes(Request $request, ?Discount $discount = null): array
    {
        $request->merge([
            'name' => PersianDigits::normalizePersianText(trim((string) $request->input('name', ''))),
            'code' => $this->normalizeCode($request->input('code')),
            'applies_to' => trim((string) $request->input('applies_to', '')),
            'discount_type' => trim((string) $request->input('discount_type', '')),
            'value' => $this->normalizeNumberInput($request->input('value')),
            'max_discount_amount' => $this->normalizeNumberInput($request->input('max_discount_amount')),
            'min_order_amount' => $this->normalizeNumberInput($request->input('min_order_amount')),
            'service_category_id' => $this->normalizeNumberInput($request->input('service_category_id')),
            'service_id' => $this->normalizeNumberInput($request->input('service_id')),
            'usage_limit' => $this->normalizeNumberInput($request->input('usage_limit')),
            'per_patient_limit' => $this->normalizeNumberInput($request->input('per_patient_limit')),
            'is_active' => $request->boolean('is_active') ? '1' : '0',
        ]);

        // Date inputs: the visible Jalali field wins when it parses; otherwise the
        // hidden Gregorian value synced by the picker is used. Both formats accepted.
        [$startsAt, $startsInvalid] = $this->resolveDateInput($request, 'starts_at');
        [$endsAt, $endsInvalid] = $this->resolveDateInput($request, 'ends_at');

        if ($startsInvalid) {
            throw ValidationException::withMessages([
                'starts_at' => 'تاریخ شروع اعتبار معتبر نیست؛ لطفاً از تقویم شمسی انتخاب کنید یا به شکل ۱۴۰۵/۱۰/۱۱ بنویسید.',
                'starts_at_jalali' => 'تاریخ شروع اعتبار معتبر نیست؛ لطفاً از تقویم شمسی انتخاب کنید یا به شکل ۱۴۰۵/۱۰/۱۱ بنویسید.',
            ]);
        }

        if ($endsInvalid) {
            throw ValidationException::withMessages([
                'ends_at' => 'تاریخ پایان اعتبار معتبر نیست؛ لطفاً از تقویم شمسی انتخاب کنید یا به شکل ۱۴۰۵/۱۰/۱۱ بنویسید.',
                'ends_at_jalali' => 'تاریخ پایان اعتبار معتبر نیست؛ لطفاً از تقویم شمسی انتخاب کنید یا به شکل ۱۴۰۵/۱۰/۱۱ بنویسید.',
            ]);
        }

        $discountType = (string) $request->input('discount_type', '');

        $valueRules = ['required', 'numeric', 'min:0'];

        if ($discountType === 'percentage') {
            $valueRules[] = 'max:100';
        } else {
            $valueRules[] = 'max:100000000000';
        }

        $codeUnique = Rule::unique('discounts', 'code');

        if ($discount !== null) {
            $codeUnique->ignore($discount->id);
        }

        $validator = validator([
            'name' => $request->input('name'),
            'code' => $request->input('code'),
            'applies_to' => $request->input('applies_to'),
            'discount_type' => $request->input('discount_type'),
            'value' => $request->input('value'),
            'max_discount_amount' => $request->input('max_discount_amount'),
            'min_order_amount' => $request->input('min_order_amount'),
            'service_category_id' => $request->input('service_category_id'),
            'service_id' => $request->input('service_id'),
            'usage_limit' => $request->input('usage_limit'),
            'per_patient_limit' => $request->input('per_patient_limit'),
        ], [
            'name' => ['required', 'string', 'max:190'],
            'code' => ['nullable', 'string', 'max:40', 'regex:/^[A-Z0-9_\-]+$/', $codeUnique],
            'applies_to' => ['required', 'string', Rule::in(self::APPLIES_TO)],
            'discount_type' => ['required', 'string', Rule::in(self::DISCOUNT_TYPES)],
            'value' => $valueRules,
            'max_discount_amount' => ['nullable', 'numeric', 'min:1', 'max:100000000000'],
            'min_order_amount' => ['nullable', 'numeric', 'min:0', 'max:100000000000'],
            'service_category_id' => ['nullable', 'integer', Rule::exists('service_categories', 'id')],
            'service_id' => ['nullable', 'integer', Rule::exists('services', 'id')],
            'usage_limit' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'per_patient_limit' => ['nullable', 'integer', 'min:1', 'max:1000000'],
        ], [
            'name.required' => 'نام تخفیف را بنویسید.',
            'name.max' => 'نام تخفیف حداکثر ۱۹۰ کاراکتر است.',
            'code.max' => 'کد تخفیف حداکثر ۴۰ کاراکتر است.',
            'code.regex' => 'کد تخفیف فقط می‌تواند شامل حروف انگلیسی، اعداد، خط تیره و زیرخط باشد.',
            'code.unique' => 'این کد تخفیف قبلاً ثبت شده است؛ کد دیگری انتخاب کنید.',
            'applies_to.required' => 'محدودهٔ کاربرد تخفیف را انتخاب کنید.',
            'applies_to.in' => 'محدودهٔ کاربرد انتخاب‌شده معتبر نیست.',
            'discount_type.required' => 'نوع تخفیف را انتخاب کنید.',
            'discount_type.in' => 'نوع تخفیف انتخاب‌شده معتبر نیست.',
            'value.required' => 'مقدار تخفیف را وارد کنید.',
            'value.numeric' => 'مقدار تخفیف باید عدد باشد.',
            'value.min' => 'مقدار تخفیف نمی‌تواند منفی باشد.',
            'value.max' => $discountType === 'percentage'
                ? 'درصد تخفیف حداکثر ۱۰۰ است.'
                : 'مبلغ تخفیف از حد مجاز بیشتر است.',
            'max_discount_amount.numeric' => 'سقف مبلغ تخفیف باید عدد باشد.',
            'max_discount_amount.min' => 'سقف مبلغ تخفیف باید حداقل ۱ تومان باشد.',
            'max_discount_amount.max' => 'سقف مبلغ تخفیف بیش از حد مجاز است.',
            'min_order_amount.numeric' => 'حداقل مبلغ سفارش باید عدد باشد.',
            'min_order_amount.min' => 'حداقل مبلغ سفارش نمی‌تواند منفی باشد.',
            'min_order_amount.max' => 'حداقل مبلغ سفارش بیش از حد مجاز است.',
            'service_category_id.integer' => 'دستهٔ خدمت انتخاب‌شده معتبر نیست.',
            'service_category_id.exists' => 'دستهٔ خدمت انتخاب‌شده پیدا نشد.',
            'service_id.integer' => 'خدمت انتخاب‌شده معتبر نیست.',
            'service_id.exists' => 'خدمت انتخاب‌شده پیدا نشد.',
            'usage_limit.integer' => 'سقف تعداد استفاده باید عدد صحیح باشد.',
            'usage_limit.min' => 'سقف تعداد استفاده باید حداقل ۱ باشد.',
            'usage_limit.max' => 'سقف تعداد استفاده بیش از حد مجاز است.',
            'per_patient_limit.integer' => 'سقف استفادهٔ هر بیمار باید عدد صحیح باشد.',
            'per_patient_limit.min' => 'سقف استفادهٔ هر بیمار باید حداقل ۱ باشد.',
            'per_patient_limit.max' => 'سقف استفادهٔ هر بیمار بیش از حد مجاز است.',
        ])->validate();

        $serviceCategoryId = ($validator['service_category_id'] ?? null) !== null ? (int) $validator['service_category_id'] : null;
        $serviceId = ($validator['service_id'] ?? null) !== null ? (int) $validator['service_id'] : null;

        if ($validator['applies_to'] === 'service' && $serviceId === null) {
            throw ValidationException::withMessages([
                'service_id' => 'وقتی «خدمت خاص» را انتخاب می‌کنید، باید یک خدمت هم مشخص کنید.',
            ]);
        }

        if ($serviceId !== null) {
            $service = Service::withTrashed()->find($serviceId);

            if ($service === null) {
                throw ValidationException::withMessages([
                    'service_id' => 'خدمت انتخاب‌شده پیدا نشد.',
                ]);
            }

            if ($serviceCategoryId !== null && (int) $service->service_category_id !== $serviceCategoryId) {
                throw ValidationException::withMessages([
                    'service_id' => 'خدمت انتخاب‌شده متعلق به این دستهٔ خدمت نیست.',
                ]);
            }
        }

        $usageLimit = ($validator['usage_limit'] ?? null) !== null ? (int) $validator['usage_limit'] : null;
        $perPatientLimit = ($validator['per_patient_limit'] ?? null) !== null ? (int) $validator['per_patient_limit'] : null;

        if ($usageLimit !== null && $perPatientLimit !== null && $perPatientLimit > $usageLimit) {
            throw ValidationException::withMessages([
                'per_patient_limit' => 'سقف استفادهٔ هر بیمار نمی‌تواند از سقف کل استفاده بیشتر باشد.',
            ]);
        }

        if ($startsAt !== null && $endsAt !== null && $endsAt->copy()->startOfDay()->lt($startsAt->copy()->startOfDay())) {
            throw ValidationException::withMessages([
                'ends_at' => 'تاریخ پایان اعتبار نباید قبل از تاریخ شروع باشد.',
                'ends_at_jalali' => 'تاریخ پایان اعتبار نباید قبل از تاریخ شروع باشد.',
            ]);
        }

        $isFixed = $validator['discount_type'] === 'fixed';
        $value = (float) $validator['value'];
        $valueStored = $isFixed ? round($value * 10, 2) : $value;

        $maxDiscount = ($validator['max_discount_amount'] ?? null) !== null
            ? round((float) $validator['max_discount_amount'] * 10, 2)
            : null;

        $minOrder = ($validator['min_order_amount'] ?? null) !== null
            ? round((float) $validator['min_order_amount'] * 10, 2)
            : null;

        return [
            'name' => (string) $validator['name'],
            'code' => ($validator['code'] ?? null) !== null ? (string) $validator['code'] : null,
            'applies_to' => (string) $validator['applies_to'],
            'discount_type' => (string) $validator['discount_type'],
            'value' => $valueStored,
            'max_discount_amount' => $maxDiscount,
            'min_order_amount' => $minOrder,
            'service_category_id' => $serviceCategoryId,
            'service_id' => $serviceId,
            'usage_limit' => $usageLimit,
            'per_patient_limit' => $perPatientLimit,
            'starts_at' => $startsAt?->copy()->startOfDay(),
            'ends_at' => $endsAt?->copy()->endOfDay(),
            'is_active' => $request->boolean('is_active'),
        ];
    }

    /**
     * Resolve a Jalali/Gregorian date pair (visible "{base}_jalali" + hidden "{base}").
     *
     * @return array{0: Carbon|null, 1: bool} [parsed date, invalid-input flag]
     */
    private function resolveDateInput(Request $request, string $base): array
    {
        $jalaliRaw = $request->input($base . '_jalali');
        $hiddenRaw = $request->input($base);

        $jalaliInput = is_string($jalaliRaw) ? trim(PersianDigits::toLatin($jalaliRaw)) : '';
        $hiddenInput = is_string($hiddenRaw) ? trim(PersianDigits::toLatin($hiddenRaw)) : '';

        if ($jalaliInput !== '') {
            $parsed = JalaliDate::parseInput($jalaliInput);

            if ($parsed !== null) {
                return [$parsed, false];
            }

            // The visible Jalali input was filled but unreadable; if the picker synced a
            // valid hidden Gregorian value, fall back to it, otherwise flag the error.
            if ($hiddenInput !== '' && ($hiddenParsed = JalaliDate::parseInput($hiddenInput)) !== null) {
                return [$hiddenParsed, false];
            }

            return [null, true];
        }

        if ($hiddenInput !== '') {
            $parsed = JalaliDate::parseInput($hiddenInput);

            return $parsed !== null ? [$parsed, false] : [null, true];
        }

        return [null, false];
    }

    private function normalizeNumberInput(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        // Persian decimal separator (٫) becomes a dot; thousands separators are dropped.
        $normalized = str_replace('٫', '.', PersianDigits::toLatin(trim((string) $value)));
        $normalized = str_replace([',', '،', '٬', ' ', "\u{200C}", "\u{200F}", "\u{200E}"], '', $normalized);

        return $normalized === '' ? null : $normalized;
    }

    private function normalizeCode(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $normalized = trim(PersianDigits::toLatin($value));
        $normalized = preg_replace('/\s+/u', '', $normalized) ?? $normalized;

        if ($normalized === '') {
            return null;
        }

        return mb_strtoupper($normalized, 'UTF-8');
    }

    /**
     * Flat audit_logs snapshot of a Discount row.
     *
     * @return array<string, mixed>
     */
    private function auditSnapshot(Discount $discount): array
    {
        return [
            'discount_id' => (int) $discount->id,
            'name' => (string) $discount->name,
            'code' => $discount->code,
            'applies_to' => (string) $discount->applies_to,
            'discount_type' => (string) $discount->discount_type,
            'value' => (float) $discount->value,
            'max_discount_amount' => $discount->max_discount_amount !== null ? (float) $discount->max_discount_amount : null,
            'min_order_amount' => $discount->min_order_amount !== null ? (float) $discount->min_order_amount : null,
            'service_category_id' => $discount->service_category_id,
            'service_id' => $discount->service_id,
            'usage_limit' => $discount->usage_limit,
            'per_patient_limit' => $discount->per_patient_limit,
            'starts_at' => $discount->starts_at?->toDateTimeString(),
            'ends_at' => $discount->ends_at?->toDateTimeString(),
            'is_active' => (bool) $discount->is_active,
        ];
    }

    /**
     * @return array<string, string>
     */
    private function appliesToLabels(): array
    {
        return [
            'online_booking' => 'رزرو آنلاین',
            'coupon' => 'کد کوپن',
            'loyalty' => 'باشگاه وفاداری',
            'service' => 'خدمت خاص',
            'all' => 'همهٔ نوبت‌ها',
        ];
    }

    /**
     * @return array<string, string>
     */
    private function discountTypeLabels(): array
    {
        return [
            'percentage' => 'درصدی',
            'fixed' => 'مبلغ ثابت',
        ];
    }
}
