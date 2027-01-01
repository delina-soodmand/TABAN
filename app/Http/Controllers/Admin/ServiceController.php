<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\InteractsWithAdminPanel;
use App\Http\Controllers\Controller;
use App\Models\Device;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Support\PersianDigits;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Service categories and services (services + service_categories) — full CRUD.
 *
 * Prices are stored in IRR (Rials); every form accepts Toman and converts
 * (* 10) before saving, and the views divide by 10 for display. The service-
 * level online discount override and the online-booking switch exist in the
 * 2026_01_02_000001 migration and are editable here.
 *
 * Added in the CRUD slice:
 *   - create()/store() for new services (with optional service_device sync)
 *   - destroy() — blocked while appointments or working_hours reference it
 *   - storeCategory()/updateCategory()/toggleCategory()
 *   - update() also accepts the full edit fields and syncs service_device only
 *     when the form marks devices_submitted / sends devices[] (so the legacy
 *     quick-edit form never wipes existing device links).
 *
 * Eager-load closures are intentionally UNTYPED — the Laravel 13 eager-load
 * fix is preserved.
 */
class ServiceController extends Controller
{
    use InteractsWithAdminPanel;

    /** Max Toman amount accepted by the forms (same ceiling as the original update()). */
    private const MAX_TOMAN = '100000000000';

    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));
        $categoryId = $this->positiveIntOrNull($request->query('category_id'));
        $state = trim((string) $request->query('state', ''));

        if (! in_array($state, ['active', 'inactive'], true)) {
            $state = '';
        }

        $query = Service::query()
            ->with(['service_category', 'devices'])
            ->withCount(['appointments', 'devices']);

        if ($categoryId !== null) {
            $query->where('service_category_id', $categoryId);
        }

        if ($state === 'active') {
            $query->where('is_active', true);
        } elseif ($state === 'inactive') {
            $query->where('is_active', false);
        }

        if ($search !== '') {
            $like = '%' . PersianDigits::toLatin($search) . '%';

            $query->where(function (EloquentBuilder $q) use ($like): void {
                $q->where('name', 'like', $like)
                    ->orWhere('code', 'like', $like)
                    ->orWhere('description', 'like', $like);
            });
        }

        $services = $query
            ->orderBy('name')
            ->paginate(20)
            ->withQueryString();

        $categories = ServiceCategory::query()
            ->withCount('services')
            ->orderBy('name')
            ->get();

        $devices = Device::query()
            ->orderBy('name')
            ->get(['id', 'name', 'is_active']);

        return view('admin.pages.services.index', array_merge([
            'services' => $services,
            'categories' => $categories,
            'devices' => $devices,
            'search' => $search,
            'categoryId' => $categoryId,
            'state' => $state,
        ], $this->adminLayoutData()));
    }

    /**
     * GET /admin/services/create
     */
    public function create(): View
    {
        $categories = ServiceCategory::query()
            ->withCount('services')
            ->orderBy('name')
            ->get();

        $devices = Device::query()
            ->orderBy('name')
            ->get(['id', 'name', 'is_active']);

        return view('admin.pages.services.create', array_merge([
            'service' => new Service([
                'duration_minutes' => 30,
                'is_active' => true,
                'online_booking_enabled' => true,
            ]),
            'categories' => $categories,
            'devices' => $devices,
        ], $this->adminLayoutData()));
    }

    /**
     * POST /admin/services
     */
    public function store(Request $request): RedirectResponse
    {
        $this->normalizeServiceInput($request, true);

        $validated = $request->validate([
            'service_category_id' => ['nullable', 'integer', 'exists:service_categories,id'],
            'code' => ['required', 'string', 'max:64', 'regex:/^[A-Za-z0-9_\-\.]+$/', Rule::unique('services', 'code')],
            'name' => ['required', 'string', 'max:190'],
            'description' => ['nullable', 'string', 'max:2000'],
            'prep_instructions' => ['nullable', 'string', 'max:2000'],
            'duration_minutes' => ['required', 'integer', 'min:5', 'max:600'],
            'buffer_before_minutes' => ['nullable', 'integer', 'min:0', 'max:240'],
            'buffer_after_minutes' => ['nullable', 'integer', 'min:0', 'max:240'],
            'capacity_per_slot' => ['nullable', 'integer', 'min:1', 'max:100'],
            'price_toman' => ['required', 'numeric', 'min:0', 'max:' . self::MAX_TOMAN],
            'deposit_toman' => ['required', 'numeric', 'min:0', 'max:' . self::MAX_TOMAN],
            'online_discount_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'requires_phone_call' => ['nullable', 'boolean'],
            'requires_extra_info_form' => ['nullable', 'boolean'],
            'requires_referral' => ['nullable', 'boolean'],
            'online_booking_enabled' => ['nullable', 'boolean'],
            'booking_lead_time_minutes' => ['nullable', 'integer', 'min:0', 'max:10080'],
            'cancellation_deadline_hours' => ['nullable', 'integer', 'min:1', 'max:720'],
            'is_active' => ['nullable', 'boolean'],
            'devices' => ['nullable', 'array', 'max:50'],
            'devices.*' => ['integer', 'distinct', Rule::exists('devices', 'id')->whereNull('deleted_at')],
        ], $this->serviceValidationMessages());

        $deviceIds = array_values(array_map('intval', $validated['devices'] ?? []));

        $service = DB::transaction(function () use ($validated, $deviceIds): Service {
            $service = Service::query()->create([
                'service_category_id' => $validated['service_category_id'] ?? null,
                'code' => (string) $validated['code'],
                'name' => (string) $validated['name'],
                'description' => $validated['description'] ?? null,
                'prep_instructions' => $validated['prep_instructions'] ?? null,
                'duration_minutes' => (int) $validated['duration_minutes'],
                'buffer_before_minutes' => (int) ($validated['buffer_before_minutes'] ?? 0),
                'buffer_after_minutes' => (int) ($validated['buffer_after_minutes'] ?? 0),
                'capacity_per_slot' => (int) ($validated['capacity_per_slot'] ?? 1),
                'price' => round(((float) $validated['price_toman']) * 10, 2),
                'deposit_amount' => round(((float) $validated['deposit_toman']) * 10, 2),
                'online_discount_percent' => ($validated['online_discount_percent'] ?? null) === null
                    ? null
                    : (float) $validated['online_discount_percent'],
                'requires_phone_call' => (bool) ($validated['requires_phone_call'] ?? false),
                'requires_extra_info_form' => (bool) ($validated['requires_extra_info_form'] ?? false),
                'requires_referral' => (bool) ($validated['requires_referral'] ?? false),
                'online_booking_enabled' => (bool) ($validated['online_booking_enabled'] ?? true),
                'booking_lead_time_minutes' => (int) ($validated['booking_lead_time_minutes'] ?? 0),
                'cancellation_deadline_hours' => ($validated['cancellation_deadline_hours'] ?? null) === null
                    ? null
                    : (int) $validated['cancellation_deadline_hours'],
                'is_active' => (bool) ($validated['is_active'] ?? true),
            ]);

            // service_device pivot: sync only when devices exist / were selected.
            if ($deviceIds !== []) {
                $service->devices()->sync($deviceIds);
            }

            return $service;
        });

        $this->writeAuditLog(
            $request,
            'service.created',
            $service,
            null,
            [],
            [
                'service_id' => (int) $service->id,
                'service_category_id' => $service->service_category_id,
                'code' => $service->code,
                'name' => $service->name,
                'price' => (float) $service->price,
                'deposit_amount' => (float) $service->deposit_amount,
                'duration_minutes' => (int) $service->duration_minutes,
                'online_discount_percent' => $service->online_discount_percent,
                'is_active' => (bool) $service->is_active,
                'online_booking_enabled' => (bool) $service->online_booking_enabled,
                'devices' => $deviceIds,
            ],
        );

        return redirect()
            ->route('admin.services.index')
            ->with('success', 'خدمت «' . $service->name . '» ساخته شد.');
    }

    /**
     * PATCH /admin/services/{service}
     * Updates price / deposit / discount / duration / active flags, plus the
     * full edit fields (name, code, category, settings, devices) when present.
     */
    public function update(Request $request, Service $service): RedirectResponse
    {
        $this->normalizeServiceInput($request, false);

        $codeUnique = Rule::unique('services', 'code')->ignore($service->id);

        $validated = $request->validate([
            'price_toman' => ['required', 'numeric', 'min:0', 'max:' . self::MAX_TOMAN],
            'deposit_toman' => ['required', 'numeric', 'min:0', 'max:' . self::MAX_TOMAN],
            'duration_minutes' => ['required', 'integer', 'min:5', 'max:600'],
            'online_discount_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'is_active' => ['required', 'boolean'],
            'online_booking_enabled' => ['required', 'boolean'],

            // Extended fields — optional so the legacy quick-edit form keeps working.
            'name' => ['sometimes', 'required', 'string', 'max:190'],
            'code' => ['sometimes', 'required', 'string', 'max:64', 'regex:/^[A-Za-z0-9_\-\.]+$/', $codeUnique],
            'service_category_id' => ['sometimes', 'nullable', 'integer', 'exists:service_categories,id'],
            'description' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'prep_instructions' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'buffer_before_minutes' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:240'],
            'buffer_after_minutes' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:240'],
            'capacity_per_slot' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:100'],
            'requires_phone_call' => ['sometimes', 'nullable', 'boolean'],
            'requires_extra_info_form' => ['sometimes', 'nullable', 'boolean'],
            'requires_referral' => ['sometimes', 'nullable', 'boolean'],
            'booking_lead_time_minutes' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:10080'],
            'cancellation_deadline_hours' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:720'],
            'devices_submitted' => ['sometimes', 'nullable', 'boolean'],
            'devices' => ['sometimes', 'nullable', 'array', 'max:50'],
            'devices.*' => ['integer', 'distinct', Rule::exists('devices', 'id')->whereNull('deleted_at')],
        ], $this->serviceValidationMessages());

        $syncDevices = array_key_exists('devices_submitted', $validated) || array_key_exists('devices', $validated);

        $old = [
            'service_category_id' => $service->service_category_id,
            'code' => $service->code,
            'name' => $service->name,
            'description' => $service->description,
            'prep_instructions' => $service->prep_instructions,
            'price' => (float) $service->price,
            'deposit_amount' => (float) $service->deposit_amount,
            'duration_minutes' => (int) $service->duration_minutes,
            'buffer_before_minutes' => (int) $service->buffer_before_minutes,
            'buffer_after_minutes' => (int) $service->buffer_after_minutes,
            'capacity_per_slot' => (int) $service->capacity_per_slot,
            'online_discount_percent' => $service->online_discount_percent,
            'requires_phone_call' => (bool) $service->requires_phone_call,
            'requires_extra_info_form' => (bool) $service->requires_extra_info_form,
            'requires_referral' => (bool) $service->requires_referral,
            'online_booking_enabled' => $service->online_booking_enabled === null ? null : (bool) $service->online_booking_enabled,
            'booking_lead_time_minutes' => (int) $service->booking_lead_time_minutes,
            'cancellation_deadline_hours' => $service->cancellation_deadline_hours,
            'is_active' => (bool) $service->is_active,
        ];

        $oldDeviceIds = null;

        if ($syncDevices) {
            $oldDeviceIds = $service->devices()->pluck('devices.id')->map(static fn ($id): int => (int) $id)->all();
            $old['devices'] = $oldDeviceIds;
        }

        $newDeviceIds = null;

        DB::transaction(function () use ($service, $validated, $syncDevices, &$newDeviceIds): void {
            $service->price = round(((float) $validated['price_toman']) * 10, 2);
            $service->deposit_amount = round(((float) $validated['deposit_toman']) * 10, 2);
            $service->duration_minutes = (int) $validated['duration_minutes'];

            if (array_key_exists('online_discount_percent', $validated)) {
                $service->online_discount_percent = $validated['online_discount_percent'] === null
                    ? null
                    : (float) $validated['online_discount_percent'];
            }

            $service->is_active = (bool) $validated['is_active'];
            $service->online_booking_enabled = (bool) $validated['online_booking_enabled'];

            if (array_key_exists('name', $validated)) {
                $service->name = (string) $validated['name'];
            }

            if (array_key_exists('code', $validated)) {
                $service->code = (string) $validated['code'];
            }

            if (array_key_exists('service_category_id', $validated)) {
                $service->service_category_id = $validated['service_category_id'] === null
                    ? null
                    : (int) $validated['service_category_id'];
            }

            if (array_key_exists('description', $validated)) {
                $service->description = $validated['description'];
            }

            if (array_key_exists('prep_instructions', $validated)) {
                $service->prep_instructions = $validated['prep_instructions'];
            }

            if (array_key_exists('buffer_before_minutes', $validated)) {
                $service->buffer_before_minutes = (int) ($validated['buffer_before_minutes'] ?? 0);
            }

            if (array_key_exists('buffer_after_minutes', $validated)) {
                $service->buffer_after_minutes = (int) ($validated['buffer_after_minutes'] ?? 0);
            }

            if (array_key_exists('capacity_per_slot', $validated)) {
                $service->capacity_per_slot = (int) ($validated['capacity_per_slot'] ?? 1);
            }

            if (array_key_exists('requires_phone_call', $validated)) {
                $service->requires_phone_call = (bool) ($validated['requires_phone_call'] ?? false);
            }

            if (array_key_exists('requires_extra_info_form', $validated)) {
                $service->requires_extra_info_form = (bool) ($validated['requires_extra_info_form'] ?? false);
            }

            if (array_key_exists('requires_referral', $validated)) {
                $service->requires_referral = (bool) ($validated['requires_referral'] ?? false);
            }

            if (array_key_exists('booking_lead_time_minutes', $validated)) {
                $service->booking_lead_time_minutes = (int) ($validated['booking_lead_time_minutes'] ?? 0);
            }

            if (array_key_exists('cancellation_deadline_hours', $validated)) {
                $service->cancellation_deadline_hours = $validated['cancellation_deadline_hours'] === null
                    ? null
                    : (int) $validated['cancellation_deadline_hours'];
            }

            $service->save();

            if ($syncDevices) {
                $newDeviceIds = array_values(array_map('intval', $validated['devices'] ?? []));
                $service->devices()->sync($newDeviceIds);
                $service->unsetRelation('devices');
            }
        });

        $newValues = [
            'service_id' => (int) $service->id,
            'service_category_id' => $service->service_category_id,
            'code' => $service->code,
            'name' => $service->name,
            'description' => $service->description,
            'prep_instructions' => $service->prep_instructions,
            'price' => (float) $service->price,
            'deposit_amount' => (float) $service->deposit_amount,
            'duration_minutes' => (int) $service->duration_minutes,
            'buffer_before_minutes' => (int) $service->buffer_before_minutes,
            'buffer_after_minutes' => (int) $service->buffer_after_minutes,
            'capacity_per_slot' => (int) $service->capacity_per_slot,
            'online_discount_percent' => $service->online_discount_percent,
            'requires_phone_call' => (bool) $service->requires_phone_call,
            'requires_extra_info_form' => (bool) $service->requires_extra_info_form,
            'requires_referral' => (bool) $service->requires_referral,
            'online_booking_enabled' => (bool) $service->online_booking_enabled,
            'booking_lead_time_minutes' => (int) $service->booking_lead_time_minutes,
            'cancellation_deadline_hours' => $service->cancellation_deadline_hours,
            'is_active' => (bool) $service->is_active,
        ];

        if ($syncDevices) {
            $newValues['devices'] = $newDeviceIds ?? [];
        }

        $this->writeAuditLog(
            $request,
            'service.updated',
            $service,
            null,
            $old,
            $newValues,
        );

        return back()->with('success', 'خدمت «' . $service->name . '» به‌روزرسانی شد.');
    }

    /**
     * DELETE /admin/services/{service}
     * Blocked while appointments or working_hours reference the service.
     */
    public function destroy(Request $request, Service $service): RedirectResponse
    {
        $appointmentsCount = $service->appointments()->count();
        $workingHoursCount = $service->working_hours()->count();

        if ($appointmentsCount > 0 || $workingHoursCount > 0) {
            return back()->with('error',
                'خدمت «' . $service->name . '» قابل حذف نیست: '
                . $appointmentsCount . ' نوبت و ' . $workingHoursCount . ' ساعت کاری به آن وابسته است. '
                . 'برای کنار گذاشتن این خدمت، به‌جای حذف آن را غیرفعال کنید یا رزرو آنلاین آن را ببندید.'
            );
        }

        $snapshot = [
            'service_id' => (int) $service->id,
            'service_category_id' => $service->service_category_id,
            'code' => $service->code,
            'name' => $service->name,
            'price' => (float) $service->price,
            'deposit_amount' => (float) $service->deposit_amount,
            'duration_minutes' => (int) $service->duration_minutes,
            'is_active' => (bool) $service->is_active,
            'online_booking_enabled' => (bool) $service->online_booking_enabled,
        ];

        // Service uses SoftDeletes: the row is archived, not physically removed.
        $service->delete();

        $this->writeAuditLog($request, 'service.deleted', $service, null, $snapshot, []);

        return back()->with('success', 'خدمت «' . $service->name . '» حذف (بایگانی) شد.');
    }

    /**
     * PATCH /admin/services/{service}/toggle
     */
    public function toggle(Request $request, Service $service): RedirectResponse
    {
        $old = (bool) $service->is_active;
        $service->is_active = ! $old;
        $service->save();

        $this->writeAuditLog(
            $request,
            'service.toggled',
            $service,
            null,
            ['is_active' => $old],
            ['service_id' => (int) $service->id, 'is_active' => (bool) $service->is_active],
        );

        return back()->with('success', $service->is_active
            ? 'خدمت «' . $service->name . '» فعال شد.'
            : 'خدمت «' . $service->name . '» غیرفعال شد.');
    }

    /**
     * POST /admin/services/categories
     */
    public function storeCategory(Request $request): RedirectResponse
    {
        $this->normalizeCategoryInput($request);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:190'],
            'slug' => ['nullable', 'string', 'max:190', 'regex:/^[\p{L}\p{N}\-\_]+$/u', Rule::unique('service_categories', 'slug')],
            'description' => ['nullable', 'string', 'max:1000'],
            'is_active' => ['nullable', 'boolean'],
        ], $this->categoryValidationMessages());

        $slug = isset($validated['slug']) && $validated['slug'] !== null && $validated['slug'] !== ''
            ? (string) $validated['slug']
            : $this->uniqueCategorySlug((string) $validated['name']);

        $category = ServiceCategory::query()->create([
            'name' => (string) $validated['name'],
            'slug' => $slug,
            'description' => $validated['description'] ?? null,
            'is_active' => array_key_exists('is_active', $validated) ? (bool) $validated['is_active'] : true,
        ]);

        $this->writeAuditLog(
            $request,
            'service_category.created',
            $category,
            null,
            [],
            [
                'service_category_id' => (int) $category->id,
                'name' => $category->name,
                'slug' => $category->slug,
                'description' => $category->description,
                'is_active' => (bool) $category->is_active,
            ],
        );

        return back()->with('success', 'دستهٔ خدمت «' . $category->name . '» ساخته شد.');
    }

    /**
     * PATCH /admin/services/categories/{serviceCategory}
     */
    public function updateCategory(Request $request, ServiceCategory $serviceCategory): RedirectResponse
    {
        $this->normalizeCategoryInput($request);

        $slugUnique = Rule::unique('service_categories', 'slug')->ignore($serviceCategory->id);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:190'],
            'slug' => ['nullable', 'string', 'max:190', 'regex:/^[\p{L}\p{N}\-\_]+$/u', $slugUnique],
            'description' => ['nullable', 'string', 'max:1000'],
            'is_active' => ['nullable', 'boolean'],
        ], $this->categoryValidationMessages());

        $old = [
            'name' => $serviceCategory->name,
            'slug' => $serviceCategory->slug,
            'description' => $serviceCategory->description,
            'is_active' => (bool) $serviceCategory->is_active,
        ];

        $slug = isset($validated['slug']) && $validated['slug'] !== null && $validated['slug'] !== ''
            ? (string) $validated['slug']
            : $serviceCategory->slug;

        $serviceCategory->name = (string) $validated['name'];
        $serviceCategory->slug = $slug;
        $serviceCategory->description = $validated['description'] ?? null;

        if (array_key_exists('is_active', $validated)) {
            $serviceCategory->is_active = (bool) $validated['is_active'];
        }

        $serviceCategory->save();

        $this->writeAuditLog(
            $request,
            'service_category.updated',
            $serviceCategory,
            null,
            $old,
            [
                'service_category_id' => (int) $serviceCategory->id,
                'name' => $serviceCategory->name,
                'slug' => $serviceCategory->slug,
                'description' => $serviceCategory->description,
                'is_active' => (bool) $serviceCategory->is_active,
            ],
        );

        return back()->with('success', 'دستهٔ خدمت «' . $serviceCategory->name . '» به‌روزرسانی شد.');
    }

    /**
     * PATCH /admin/services/categories/{serviceCategory}/toggle
     */
    public function toggleCategory(Request $request, ServiceCategory $serviceCategory): RedirectResponse
    {
        $old = (bool) $serviceCategory->is_active;
        $serviceCategory->is_active = ! $old;
        $serviceCategory->save();

        $this->writeAuditLog(
            $request,
            'service_category.toggled',
            $serviceCategory,
            null,
            ['is_active' => $old],
            ['service_category_id' => (int) $serviceCategory->id, 'is_active' => (bool) $serviceCategory->is_active],
        );

        return back()->with('success', $serviceCategory->is_active
            ? 'دستهٔ خدمت «' . $serviceCategory->name . '» فعال شد.'
            : 'دستهٔ خدمت «' . $serviceCategory->name . '» غیرفعال شد.');
    }

    // ---------------------------------------------------------------------
    // Helpers
    // ---------------------------------------------------------------------

    private function positiveIntOrNull(mixed $value): ?int
    {
        if (! is_numeric($value)) {
            return null;
        }

        $int = (int) $value;

        return $int > 0 ? $int : null;
    }

    /**
     * Convert Persian/Arabic digits to Latin for money/percent/integer fields
     * BEFORE validation, and trim text fields. Empty optional numerics become
     * null so the nullable rules accept them.
     */
    private function normalizeServiceInput(Request $request, bool $isCreate): void
    {
        $numericKeys = [
            'price_toman',
            'deposit_toman',
            'duration_minutes',
            'online_discount_percent',
            'buffer_before_minutes',
            'buffer_after_minutes',
            'capacity_per_slot',
            'booking_lead_time_minutes',
            'cancellation_deadline_hours',
        ];

        foreach ($numericKeys as $key) {
            if (! $request->has($key)) {
                continue;
            }

            $converted = trim(PersianDigits::toLatin((string) $request->input($key)));
            $request->merge([$key => $converted === '' ? null : $converted]);
        }

        if ($isCreate || $request->has('code')) {
            $code = trim(PersianDigits::toLatin((string) $request->input('code', '')));
            $request->merge(['code' => strtoupper($code)]);
        }

        if ($isCreate || $request->has('name')) {
            $request->merge(['name' => trim((string) $request->input('name', ''))]);
        }

        foreach (['description', 'prep_instructions'] as $textKey) {
            if ($isCreate || $request->has($textKey)) {
                $text = trim((string) $request->input($textKey, ''));
                $request->merge([$textKey => $text === '' ? null : $text]);
            }
        }
    }

    private function normalizeCategoryInput(Request $request): void
    {
        $slug = strtolower(trim(PersianDigits::toLatin((string) $request->input('slug', ''))));
        $description = trim((string) $request->input('description', ''));

        $request->merge([
            'name' => trim((string) $request->input('name', '')),
            'slug' => $slug === '' ? null : $slug,
            'description' => $description === '' ? null : $description,
        ]);
    }

    private function uniqueCategorySlug(string $name): string
    {
        $base = Str::slug($name);
        $base = trim((string) preg_replace('/[^\p{L}\p{N}\-\_]+/u', '-', $base), '-');

        if ($base === '') {
            $base = 'category-' . time();
        }

        $candidate = $base;
        $counter = 2;

        while (ServiceCategory::query()->where('slug', $candidate)->exists()) {
            $candidate = $base . '-' . $counter;
            $counter++;
        }

        return $candidate;
    }

    /**
     * @return array<string, string>
     */
    private function serviceValidationMessages(): array
    {
        return [
            'price_toman.required' => 'مبلغ خدمت (تومان) را وارد کنید.',
            'price_toman.numeric' => 'مبلغ خدمت باید عدد باشد.',
            'price_toman.min' => 'مبلغ خدمت نمی‌تواند منفی باشد.',
            'price_toman.max' => 'مبلغ خدمت از سقف مجاز بیشتر است.',
            'deposit_toman.required' => 'مبلغ بیعانه (تومان) را وارد کنید.',
            'deposit_toman.numeric' => 'مبلغ بیعانه باید عدد باشد.',
            'deposit_toman.min' => 'مبلغ بیعانه نمی‌تواند منفی باشد.',
            'deposit_toman.max' => 'مبلغ بیعانه از سقف مجاز بیشتر است.',
            'duration_minutes.required' => 'مدت خدمت (دقیقه) را وارد کنید.',
            'duration_minutes.integer' => 'مدت خدمت باید عدد صحیح باشد.',
            'duration_minutes.min' => 'مدت خدمت حداقل ۵ دقیقه است.',
            'duration_minutes.max' => 'مدت خدمت حداکثر ۶۰۰ دقیقه است.',
            'online_discount_percent.numeric' => 'درصد تخفیف آنلاین باید عدد باشد.',
            'online_discount_percent.min' => 'درصد تخفیف آنلاین نمی‌تواند منفی باشد.',
            'online_discount_percent.max' => 'درصد تخفیف آنلاین حداکثر ۱۰۰ است.',
            'is_active.required' => 'وضعیت فعال بودن خدمت ارسال نشده است.',
            'is_active.boolean' => 'وضعیت فعال بودن خدمت معتبر نیست.',
            'online_booking_enabled.required' => 'وضعیت رزرو آنلاین ارسال نشده است.',
            'online_booking_enabled.boolean' => 'وضعیت رزرو آنلاین معتبر نیست.',

            'name.required' => 'نام خدمت را وارد کنید.',
            'name.max' => 'نام خدمت حداکثر ۱۹۰ کاراکتر است.',
            'code.required' => 'کد خدمت را وارد کنید.',
            'code.max' => 'کد خدمت حداکثر ۶۴ کاراکتر است.',
            'code.regex' => 'کد خدمت فقط می‌تواند شامل حروف انگلیسی، اعداد، خط تیره، نقطه و زیرخط باشد (مثلاً MRI-BRAIN-C).',
            'code.unique' => 'این کد خدمت قبلاً برای خدمت دیگری ثبت شده است.',
            'service_category_id.integer' => 'دستهٔ خدمت انتخاب‌شده معتبر نیست.',
            'service_category_id.exists' => 'دستهٔ خدمت انتخاب‌شده پیدا نشد.',
            'description.max' => 'توضیحات خدمت حداکثر ۲۰۰۰ کاراکتر است.',
            'prep_instructions.max' => 'راهنمای آماده‌سازی بیمار حداکثر ۲۰۰۰ کاراکتر است.',
            'buffer_before_minutes.integer' => 'بافر قبل از نوبت باید عدد صحیح باشد.',
            'buffer_before_minutes.min' => 'بافر قبل از نوبت نمی‌تواند منفی باشد.',
            'buffer_before_minutes.max' => 'بافر قبل از نوبت حداکثر ۲۴۰ دقیقه است.',
            'buffer_after_minutes.integer' => 'بافر بعد از نوبت باید عدد صحیح باشد.',
            'buffer_after_minutes.min' => 'بافر بعد از نوبت نمی‌تواند منفی باشد.',
            'buffer_after_minutes.max' => 'بافر بعد از نوبت حداکثر ۲۴۰ دقیقه است.',
            'capacity_per_slot.integer' => 'ظرفیت هر اسلات باید عدد صحیح باشد.',
            'capacity_per_slot.min' => 'ظرفیت هر اسلات حداقل ۱ است.',
            'capacity_per_slot.max' => 'ظرفیت هر اسلات حداکثر ۱۰۰ است.',
            'booking_lead_time_minutes.integer' => 'مهلت رزرو باید عدد صحیح باشد.',
            'booking_lead_time_minutes.min' => 'مهلت رزرو نمی‌تواند منفی باشد.',
            'booking_lead_time_minutes.max' => 'مهلت رزرو حداکثر ۱۰۰۸۰ دقیقه است.',
            'cancellation_deadline_hours.integer' => 'مهلت لغو باید عدد صحیح باشد.',
            'cancellation_deadline_hours.min' => 'مهلت لغو حداقل ۱ ساعت است.',
            'cancellation_deadline_hours.max' => 'مهلت لغو حداکثر ۷۲۰ ساعت است.',
            'requires_phone_call.boolean' => 'وضعیت «نیاز به تماس تلفنی» معتبر نیست.',
            'requires_extra_info_form.boolean' => 'وضعیت «نیاز به فرم اطلاعات تکمیلی» معتبر نیست.',
            'requires_referral.boolean' => 'وضعیت «نیاز به معرفی‌نامه» معتبر نیست.',
            'devices.array' => 'فهرست دستگاه‌ها معتبر نیست.',
            'devices.max' => 'حداکثر ۵۰ دستگاه قابل انتخاب است.',
            'devices.*.integer' => 'دستگاه انتخاب‌شده معتبر نیست.',
            'devices.*.exists' => 'دستگاه انتخاب‌شده پیدا نشد.',
            'devices.*.distinct' => 'دستگاه‌ها نباید تکراری باشند.',
        ];
    }

    /**
     * @return array<string, string>
     */
    private function categoryValidationMessages(): array
    {
        return [
            'name.required' => 'نام دستهٔ خدمت را وارد کنید.',
            'name.string' => 'نام دستهٔ خدمت باید متن باشد.',
            'name.max' => 'نام دستهٔ خدمت حداکثر ۱۹۰ کاراکتر است.',
            'slug.max' => 'نامک (slug) حداکثر ۱۹۰ کاراکتر است.',
            'slug.regex' => 'نامک فقط می‌تواند شامل حروف، اعداد، خط تیره و زیرخط باشد.',
            'slug.unique' => 'این نامک (slug) قبلاً برای دستهٔ دیگری استفاده شده است.',
            'description.max' => 'توضیحات دسته حداکثر ۱۰۰۰ کاراکتر است.',
            'is_active.boolean' => 'وضعیت فعال بودن دسته معتبر نیست.',
        ];
    }
}
