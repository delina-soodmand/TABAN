<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\InteractsWithAdminPanel;
use App\Http\Controllers\Controller;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Support\PersianDigits;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Service categories and services (services + service_categories).
 *
 * Prices are stored in IRR (Rials); the edit form accepts Toman and converts
 * (* 10) before saving. The service-level online discount override and the
 * online-booking switch exist in the 2026_01_02_000001 migration and are
 * editable here.
 */
class ServiceController extends Controller
{
    use InteractsWithAdminPanel;

    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));
        $categoryId = $this->positiveIntOrNull($request->query('category_id'));
        $state = trim((string) $request->query('state', ''));

        if (! in_array($state, ['active', 'inactive'], true)) {
            $state = '';
        }

        $query = Service::query()
            ->with('service_category')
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

        return view('admin.pages.services.index', array_merge([
            'services' => $services,
            'categories' => $categories,
            'search' => $search,
            'categoryId' => $categoryId,
            'state' => $state,
        ], $this->adminLayoutData()));
    }

    /**
     * PATCH /admin/services/{service}
     * Updates price / deposit / discount / duration / active flags.
     */
    public function update(Request $request, Service $service): RedirectResponse
    {
        $request->merge([
            'price_toman' => PersianDigits::toLatin(trim((string) $request->input('price_toman', ''))),
            'deposit_toman' => PersianDigits::toLatin(trim((string) $request->input('deposit_toman', ''))),
            'online_discount_percent' => trim(PersianDigits::toLatin((string) $request->input('online_discount_percent', ''))) ?: null,
        ]);

        $validated = $request->validate([
            'price_toman' => ['required', 'numeric', 'min:0', 'max:100000000000'],
            'deposit_toman' => ['required', 'numeric', 'min:0', 'max:100000000000'],
            'duration_minutes' => ['required', 'integer', 'min:5', 'max:600'],
            'online_discount_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'is_active' => ['required', 'boolean'],
            'online_booking_enabled' => ['required', 'boolean'],
        ], [
            'price_toman.required' => 'مبلغ خدمت (تومان) را وارد کنید.',
            'price_toman.numeric' => 'مبلغ خدمت باید عدد باشد.',
            'price_toman.min' => 'مبلغ خدمت نمی‌تواند منفی باشد.',
            'deposit_toman.required' => 'مبلغ بیعانه (تومان) را وارد کنید.',
            'deposit_toman.numeric' => 'مبلغ بیعانه باید عدد باشد.',
            'deposit_toman.min' => 'مبلغ بیعانه نمی‌تواند منفی باشد.',
            'duration_minutes.required' => 'مدت خدمت (دقیقه) را وارد کنید.',
            'duration_minutes.integer' => 'مدت خدمت باید عدد صحیح باشد.',
            'duration_minutes.min' => 'مدت خدمت حداقل ۵ دقیقه است.',
            'duration_minutes.max' => 'مدت خدمت حداکثر ۶۰۰ دقیقه است.',
            'online_discount_percent.numeric' => 'درصد تخفیف آنلاین باید عدد باشد.',
            'online_discount_percent.min' => 'درصد تخفیف آنلاین نمی‌تواند منفی باشد.',
            'online_discount_percent.max' => 'درصد تخفیف آنلاین حداکثر ۱۰۰ است.',
            'is_active.required' => 'وضعیت فعال بودن خدمت ارسال نشده است.',
            'online_booking_enabled.required' => 'وضعیت رزرو آنلاین ارسال نشده است.',
        ]);

        $old = [
            'price' => (float) $service->price,
            'deposit_amount' => (float) $service->deposit_amount,
            'duration_minutes' => (int) $service->duration_minutes,
            'online_discount_percent' => $service->online_discount_percent,
            'is_active' => (bool) $service->is_active,
            'online_booking_enabled' => $service->online_booking_enabled === null ? null : (bool) $service->online_booking_enabled,
        ];

        $service->price = round(((float) $validated['price_toman']) * 10, 2);
        $service->deposit_amount = round(((float) $validated['deposit_toman']) * 10, 2);
        $service->duration_minutes = (int) $validated['duration_minutes'];
        $service->online_discount_percent = $validated['online_discount_percent'] === null
            ? null
            : (float) $validated['online_discount_percent'];
        $service->is_active = (bool) $validated['is_active'];
        $service->online_booking_enabled = (bool) $validated['online_booking_enabled'];
        $service->save();

        $this->writeAuditLog(
            $request,
            'service.updated',
            $service,
            null,
            $old,
            [
                'service_id' => (int) $service->id,
                'code' => $service->code,
                'price' => (float) $service->price,
                'deposit_amount' => (float) $service->deposit_amount,
                'duration_minutes' => (int) $service->duration_minutes,
                'online_discount_percent' => $service->online_discount_percent,
                'is_active' => (bool) $service->is_active,
                'online_booking_enabled' => (bool) $service->online_booking_enabled,
            ],
        );

        return back()->with('success', 'خدمت «' . $service->name . '» به‌روزرسانی شد.');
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

    private function positiveIntOrNull(mixed $value): ?int
    {
        if (! is_numeric($value)) {
            return null;
        }

        $int = (int) $value;

        return $int > 0 ? $int : null;
    }
}
