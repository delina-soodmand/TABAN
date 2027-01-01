<?php

/**
 * TABAN — routes snippet for «مدیریت کد تخفیف (Discounts CRUD) + گزارش‌های مالی و عملیاتی (Reports)»
 * ---------------------------------------------------------------------------------------------
 * Package files in this zip:
 *   app/Http/Controllers/Admin/DiscountController.php            (new)
 *   app/Http/Controllers/Admin/ReportController.php              (new)
 *   app/Http/Controllers/Admin/AuditLogController.php            (updated — no route change needed)
 *   resources/views/admin/pages/discounts/{index,_form,create,edit,show}.blade.php  (new)
 *   resources/views/admin/pages/reports/index.blade.php          (new)
 *   resources/views/admin/pages/audit-logs/index.blade.php       (updated — no route change needed)
 *
 * HOW TO INSTALL THESE ROUTES
 *   1. Open `routes/admin.php`.
 *   2. Add the two imports at the top (with the other controller imports):
 *        use App\Http\Controllers\Admin\DiscountController;
 *        use App\Http\Controllers\Admin\ReportController;
 *   3. Paste the route block below INSIDE the
 *        Route::middleware(['auth:staff', 'staff.permission'])->group(function (): void { ... })
 *      closure that already contains the `admin.audit-logs.index` route
 *      (do NOT add a new `Route::prefix('admin')->name('admin.')->group(...)` wrapper — the
 *      routes below rely on the parent group that already sets prefix `admin` and name `admin.`).
 *   4. IMPORTANT ordering: `/discounts/create` is declared BEFORE `/discounts/{discount}`
 *      (and every `{discount}` route has `->whereNumber('discount')`), so there is no
 *      collision with the wildcard route.
 *   5. The updated AuditLogController + audit-logs view keep using the EXISTING
 *      `admin.audit-logs.index` route (GET /admin/audit-logs, staff.permission:audit_logs.view).
 *      No change to that route is required.
 *
 * ROUTE NAMES & PERMISSIONS (as requested)
 *   GET    /admin/discounts                            admin.discounts.index          settings.manage|services.manage|payments.view
 *   GET    /admin/discounts/create                     admin.discounts.create         settings.manage|services.manage
 *   POST   /admin/discounts                            admin.discounts.store          settings.manage|services.manage
 *   GET    /admin/discounts/{discount}                 admin.discounts.show           settings.manage|services.manage|payments.view
 *   GET    /admin/discounts/{discount}/edit            admin.discounts.edit           settings.manage|services.manage
 *   PUT    /admin/discounts/{discount}                 admin.discounts.update         settings.manage|services.manage
 *   PATCH  /admin/discounts/{discount}/toggle-active   admin.discounts.toggle-active  settings.manage|services.manage
 *   DELETE /admin/discounts/{discount}                 admin.discounts.destroy        settings.manage|services.manage
 *   GET    /admin/reports                              admin.reports.index            payments.view|appointments.view
 *
 * OPTIONAL (sidebar links — resources/views/admin/partials/sidebar.blade.php):
 *   The sidebar is intentionally NOT included in this package. If you want menu entries:
 *     - in the «مالی و بیمه» group, after the payments link:
 *         @if($can('settings.manage', 'services.manage', 'payments.view'))
 *           <a href="{{ route('admin.discounts.index') }}"
 *              class="sidebar-link {{ $isActive('admin.discounts') }}">
 *             <span class="sidebar-link-main">
 *               <span class="sidebar-link-icon">🎫</span>
 *               <span>کدها و قواعد تخفیف</span>
 *             </span>
 *           </a>
 *         @endif
 *     - in the same group (or under «نمای کلی»):
 *         @if($can('payments.view', 'appointments.view'))
 *           <a href="{{ route('admin.reports.index') }}"
 *              class="sidebar-link {{ $isActive('admin.reports') }}">
 *             <span class="sidebar-link-main">
 *               <span class="sidebar-link-icon">📈</span>
 *               <span>گزارش‌های مالی و عملیاتی</span>
 *             </span>
 *           </a>
 *         @endif
 *
 * CSV EXPORT BUTTONS (graceful when the exports package is not installed):
 *   The Reports page shows «خروجی اکسل پرداخت‌ها (CSV)» / «خروجی اکسل نوبت‌ها (CSV)» only when
 *   Route::has('admin.exports.payments') / Route::has('admin.exports.appointments') is true, and
 *   the Audit page shows «خروجی اکسل (CSV)» only when Route::has('admin.exports.audit-logs') is
 *   true (routes installed by the exports/calendar package: GET /admin/exports/payments,
 *   /admin/exports/appointments, /admin/exports/audit-logs). Without that package the buttons
 *   are simply hidden — nothing breaks.
 *
 * ---------------------------------------------------------------------------------------------
 * >>> PASTE EVERYTHING BELOW THIS LINE (inside the authenticated + staff.permission group) <<<
 * ---------------------------------------------------------------------------------------------
 */

use App\Http\Controllers\Admin\DiscountController;
use App\Http\Controllers\Admin\ReportController;
use Illuminate\Support\Facades\Route;

// ---------- کدها و قواعد تخفیف (Discounts CRUD) ----------
Route::get('/discounts', [DiscountController::class, 'index'])
    ->middleware('staff.permission:settings.manage|services.manage|payments.view')
    ->name('discounts.index');

Route::get('/discounts/create', [DiscountController::class, 'create'])
    ->middleware('staff.permission:settings.manage|services.manage')
    ->name('discounts.create');

Route::post('/discounts', [DiscountController::class, 'store'])
    ->middleware('staff.permission:settings.manage|services.manage')
    ->name('discounts.store');

Route::get('/discounts/{discount}', [DiscountController::class, 'show'])
    ->whereNumber('discount')
    ->middleware('staff.permission:settings.manage|services.manage|payments.view')
    ->name('discounts.show');

Route::get('/discounts/{discount}/edit', [DiscountController::class, 'edit'])
    ->whereNumber('discount')
    ->middleware('staff.permission:settings.manage|services.manage')
    ->name('discounts.edit');

Route::put('/discounts/{discount}', [DiscountController::class, 'update'])
    ->whereNumber('discount')
    ->middleware('staff.permission:settings.manage|services.manage')
    ->name('discounts.update');

Route::patch('/discounts/{discount}/toggle-active', [DiscountController::class, 'toggleActive'])
    ->whereNumber('discount')
    ->middleware('staff.permission:settings.manage|services.manage')
    ->name('discounts.toggle-active');

Route::delete('/discounts/{discount}', [DiscountController::class, 'destroy'])
    ->whereNumber('discount')
    ->middleware('staff.permission:settings.manage|services.manage')
    ->name('discounts.destroy');

// ---------- گزارش‌های مالی و عملیاتی (Reports) ----------
Route::get('/reports', [ReportController::class, 'index'])
    ->middleware('staff.permission:payments.view|appointments.view')
    ->name('reports.index');
