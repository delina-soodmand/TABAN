<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\InteractsWithAdminPanel;
use App\Http\Controllers\Controller;
use App\Models\Permission;
use App\Models\Role;
use App\Models\StaffUser;
use App\Services\Auth\StaffRoleException;
use App\Services\Auth\StaffRoleManagementService;
use App\Support\PersianDigits;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Super Admin only: admins management + role-permission matrix (permission_role).
 *
 * Access: every route in routes/admin.php is guarded by EnsureSuperAdmin::class
 * (staff guard + is_active + hasRole('admin')), and every public action calls
 * ensureSuperAdmin() as a second, controller-level line of defence.
 *
 * Safety rules (server side) are enforced atomically by
 * App\Services\Auth\StaffRoleManagementService (v2 Hardening O-01..O-04):
 *   - Only the "admin" role can reach this controller; 403 for everyone else.
 *   - The admin role itself is locked: its permissions cannot be edited
 *     (StaffUser::hasPermission() always returns true for "admin" anyway).
 *   - The signed-in Super Admin cannot demote their own account.
 *   - The last active Super Admin cannot be demoted, even when two Super Admins
 *     try to demote each other concurrently (the `admin` role row is locked inside
 *     ONE DB::transaction that also performs the mutation and writes the audit row).
 *   - permission_role is synced strictly against existing permissions.id rows.
 *   - Passwords are never written to audit_logs (redacted as "[REDACTED]").
 */
class RoleAccessController extends Controller
{
    use InteractsWithAdminPanel;

    /**
     * permissions.module => Persian group (key is safe for HTML ids).
     * Modules that belong to one Persian group share the same key/label so
     * "payments + refunds" and "staff + roles" appear once, as the brief asks.
     *
     * @var array<string, array{key: string, label: string}>
     */
    private const MODULE_GROUPS = [
        'appointments' => ['key' => 'appointments', 'label' => 'نوبت‌ها'],
        'patients' => ['key' => 'patients', 'label' => 'بیماران'],
        'imaging_results' => ['key' => 'imaging_results', 'label' => 'نتایج تصویربرداری'],
        'forms' => ['key' => 'forms', 'label' => 'فرم‌ها'],
        'services' => ['key' => 'services', 'label' => 'خدمات'],
        'doctors' => ['key' => 'doctors', 'label' => 'پزشکان'],
        'devices' => ['key' => 'devices', 'label' => 'تجهیزات'],
        'schedules' => ['key' => 'schedules', 'label' => 'برنامه کاری'],
        'branches' => ['key' => 'branches', 'label' => 'شعب'],
        'payments' => ['key' => 'payments_refunds', 'label' => 'پرداخت و استرداد'],
        'refunds' => ['key' => 'payments_refunds', 'label' => 'پرداخت و استرداد'],
        'insurances' => ['key' => 'insurances', 'label' => 'بیمه'],
        'content' => ['key' => 'content', 'label' => 'محتوا'],
        'staff' => ['key' => 'staff_roles', 'label' => 'کارکنان و نقش‌ها'],
        'roles' => ['key' => 'staff_roles', 'label' => 'کارکنان و نقش‌ها'],
        'notifications' => ['key' => 'notifications', 'label' => 'اعلان‌ها'],
        'integrations' => ['key' => 'integrations', 'label' => 'اتصال‌ها'],
        'audit_logs' => ['key' => 'audit_logs', 'label' => 'حسابرسی'],
        'settings' => ['key' => 'settings', 'label' => 'تنظیمات'],
    ];

    public function __construct(private readonly StaffRoleManagementService $staffRoles)
    {
    }

    /**
     * GET /admin/roles — admins management + role-permission matrix.
     */
    public function index(Request $request): View
    {
        $this->ensureSuperAdmin();

        $superAdmins = StaffUser::query()
            ->with('roles')
            ->whereHas('roles', static fn ($query) => $query->where('roles.name', 'admin'))
            ->orderByDesc('is_active')
            ->orderBy('name')
            ->get();

        $activeAdminsCount = $superAdmins
            ->filter(static fn (StaffUser $staffUser): bool => (bool) $staffUser->is_active)
            ->count();

        $roles = Role::query()
            ->with('permissions')
            ->orderBy('id')
            ->get();

        $permissions = Permission::query()
            ->orderBy('id')
            ->get();

        $promotableStaff = StaffUser::query()
            ->with('roles')
            ->where('is_active', true)
            ->whereDoesntHave('roles', static fn ($query) => $query->where('roles.name', 'admin'))
            ->orderBy('name')
            ->get();

        return view('admin.pages.roles.index', array_merge([
            'superAdmins' => $superAdmins,
            'activeAdminsCount' => $activeAdminsCount,
            'totalAdminsCount' => $superAdmins->count(),
            'roles' => $roles,
            'rolesCount' => $roles->count(),
            'permissions' => $permissions,
            'permissionsCount' => $permissions->count(),
            'permissionGroups' => $this->groupedPermissions($permissions),
            'promotableStaff' => $promotableStaff,
            'currentStaffId' => (int) auth('staff')->id(),
        ], $this->adminLayoutData()));
    }

    /**
     * POST /admin/roles/admins — create a brand-new Super Admin account.
     */
    public function storeAdmin(Request $request): RedirectResponse
    {
        $this->ensureSuperAdmin();
        $actor = $this->currentStaffActor();

        $email = trim((string) $request->input('email', ''));

        $data = [
            'name' => PersianDigits::normalizePersianText((string) $request->input('name', '')),
            'phone' => PersianDigits::normalizePhone((string) $request->input('phone', '')),
            'email' => $email === '' ? null : strtolower($email),
            'password' => (string) $request->input('password', ''),
            'password_confirmation' => (string) $request->input('password_confirmation', ''),
            'is_active' => $request->has('is_active')
                ? filter_var($request->input('is_active'), FILTER_VALIDATE_BOOLEAN)
                : true,
        ];

        $validated = Validator::make($data, [
            'name' => ['required', 'string', 'min:2', 'max:190'],
            'phone' => ['required', 'string', 'ir_mobile:zero', Rule::unique('staff_users', 'phone')],
            'email' => ['nullable', 'email', 'max:190', Rule::unique('staff_users', 'email')],
            'password' => ['required', 'string', 'min:8', 'max:255', 'confirmed'],
            'is_active' => ['nullable', 'boolean'],
        ], $this->validationMessages())->validate();

        try {
            $staffUser = $this->staffRoles->createSuperAdmin($actor, [
                'name' => (string) $validated['name'],
                'phone' => (string) $validated['phone'],
                'email' => $validated['email'] ?? null,
                'password' => (string) $data['password'],
                'is_active' => (bool) ($validated['is_active'] ?? true),
            ], $request);
        } catch (StaffRoleException $exception) {
            return back()->withInput()->with('error', $exception->getMessage());
        }

        return redirect()
            ->route('admin.roles.index')
            ->with('success', 'مدیر کل جدید «' . $staffUser->name . '» ساخته شد و نقش admin به او سپرده شد.');
    }

    /**
     * POST /admin/roles/admins/promote — attach the admin role to an existing
     * active staff user (their current roles are kept).
     */
    public function promoteAdmin(Request $request): RedirectResponse
    {
        $this->ensureSuperAdmin();
        $actor = $this->currentStaffActor();

        $validated = $request->validate([
            'staff_user_id' => [
                'required',
                'integer',
                Rule::exists('staff_users', 'id')->whereNull('deleted_at'),
            ],
        ], [
            'staff_user_id.required' => 'یکی از پرسنل را برای ارتقا به مدیر کل انتخاب کنید.',
            'staff_user_id.integer' => 'شناسهٔ پرسنل انتخاب‌شده معتبر نیست.',
            'staff_user_id.exists' => 'پرسنل انتخاب‌شده در جدول حساب‌های پرسنلی پیدا نشد.',
        ]);

        $staffUser = StaffUser::query()->find((int) $validated['staff_user_id']);

        if (! $staffUser) {
            return back()->withInput()->with('error', 'پرسنل انتخاب‌شده پیدا نشد.');
        }

        try {
            $result = $this->staffRoles->promoteAdmin($actor, $staffUser, $request);
        } catch (StaffRoleException $exception) {
            return back()->withInput()->with('error', $exception->getMessage());
        }

        return redirect()
            ->route('admin.roles.index')
            ->with('success', '«' . $result['staff']->name . '» به نقش مدیر کل (Super Admin) ارتقا یافت.');
    }

    /**
     * DELETE /admin/roles/admins/{staffUser} — remove only the admin role.
     * Blocked for self and for the last active Super Admin (checked under lock).
     */
    public function demoteAdmin(Request $request, StaffUser $staffUser): RedirectResponse
    {
        $this->ensureSuperAdmin();
        $actor = $this->currentStaffActor();

        try {
            $result = $this->staffRoles->demoteAdmin($actor, $staffUser, $request);
        } catch (StaffRoleException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        $message = 'نقش مدیر کل از «' . $result['staff']->name . '» برداشته شد.';

        if ($result['new_roles'] === []) {
            $message .= ' توجه: این حساب اکنون هیچ نقشی ندارد؛ تا تعیین نقش، به بخش‌های پنل دسترسی نخواهد داشت.';
        }

        return redirect()->route('admin.roles.index')->with('success', $message);
    }

    /**
     * PATCH /admin/roles/{role}/permissions — sync permission_role for one role.
     * The admin role is locked and can never be limited here.
     */
    public function updateRolePermissions(Request $request, Role $role): RedirectResponse
    {
        $this->ensureSuperAdmin();
        $actor = $this->currentStaffActor();

        if ($role->name === StaffRoleManagementService::ADMIN_ROLE) {
            return redirect()
                ->route('admin.roles.index')
                ->with('error', 'نقش مدیر کل (admin) همیشه دسترسی کامل دارد و قابل محدودکردن یا تغییر نیست.');
        }

        $validated = $request->validate([
            'permissions' => ['nullable', 'array'],
            'permissions.*' => ['required', 'integer', 'distinct', Rule::exists('permissions', 'id')],
        ], [
            'permissions.array' => 'فهرست مجوزهای ارسالی معتبر نیست.',
            'permissions.*.required' => 'شناسهٔ مجوز ارسالی خالی است.',
            'permissions.*.integer' => 'شناسهٔ مجوز ارسالی باید عدد صحیح باشد.',
            'permissions.*.distinct' => 'مجوزهای ارسالی نباید تکراری باشند.',
            'permissions.*.exists' => 'یکی از مجوزهای ارسالی در جدول permissions وجود ندارد.',
        ]);

        $submitted = $validated['permissions'] ?? [];
        $newIds = array_values(array_unique(array_map('intval', is_array($submitted) ? $submitted : [])));

        try {
            $result = $this->staffRoles->updateRolePermissions($actor, $role, $newIds, $request);
        } catch (StaffRoleException $exception) {
            return redirect()
                ->route('admin.roles.index')
                ->with('error', $exception->getMessage());
        }

        return redirect()
            ->route('admin.roles.index')
            ->with('success', 'دسترسی‌های نقش «' . $result['role']->label . '» ذخیره شد (' . PersianDigits::toPersian((string) count($result['new'])) . ' مجوز).');
    }

    // ---------------------------------------------------------------------
    // Helpers
    // ---------------------------------------------------------------------

    /**
     * Controller-level second line of defence (routes also use EnsureSuperAdmin).
     */
    private function ensureSuperAdmin(): void
    {
        $user = auth('staff')->user();

        if (! $this->staffRoles->isSuperAdmin($user instanceof StaffUser ? $user : null)) {
            abort(403, 'این بخش فقط برای مدیر کل (Super Admin) در دسترس است.');
        }
    }

    /**
     * The signed-in staff user (already checked by ensureSuperAdmin()).
     */
    private function currentStaffActor(): StaffUser
    {
        $user = auth('staff')->user();

        if (! $user instanceof StaffUser) {
            abort(403, 'این بخش فقط برای مدیر کل (Super Admin) در دسترس است.');
        }

        return $user;
    }

    /**
     * Groups all permissions by permissions.module using Persian labels,
     * preserving the seed order (permissions.id).
     *
     * @param  EloquentCollection<int, Permission>  $permissions
     * @return array<int, array{key: string, label: string, permissions: array<int, Permission>}>
     */
    private function groupedPermissions(EloquentCollection $permissions): array
    {
        $groups = [];

        foreach ($permissions as $permission) {
            $module = (string) ($permission->module ?? '');

            if (isset(self::MODULE_GROUPS[$module])) {
                $meta = self::MODULE_GROUPS[$module];
            } else {
                $safeModule = preg_replace('/[^a-z0-9_-]/i', '_', $module) ?: 'unknown';
                $meta = ['key' => 'other_' . $safeModule, 'label' => 'سایر'];
            }

            if (! isset($groups[$meta['key']])) {
                $groups[$meta['key']] = [
                    'key' => $meta['key'],
                    'label' => $meta['label'],
                    'permissions' => [],
                ];
            }

            $groups[$meta['key']]['permissions'][] = $permission;
        }

        return array_values($groups);
    }

    /**
     * @return array<string, string>
     */
    private function validationMessages(): array
    {
        return [
            'name.required' => 'نام و نام خانوادگی مدیر کل را بنویسید.',
            'name.string' => 'نام مدیر کل معتبر نیست.',
            'name.min' => 'نام مدیر کل حداقل ۲ حرف باشد.',
            'name.max' => 'نام مدیر کل حداکثر ۱۹۰ حرف است.',

            'phone.required' => 'شماره موبایل مدیر کل الزامی است.',
            'phone.ir_mobile' => 'شماره موبایل باید ۱۱ رقم و با ۰۹ شروع شود (مثلاً 09121234567 یا ۰۹۱۲۱۲۳۴۵۶۷).',
            'phone.unique' => 'این شماره موبایل قبلاً برای حساب پرسنلی دیگری ثبت شده است.',

            'email.email' => 'ایمیل وارد شده معتبر نیست.',
            'email.max' => 'ایمیل حداکثر ۱۹۰ کاراکتر است.',
            'email.unique' => 'این ایمیل قبلاً برای حساب پرسنلی دیگری ثبت شده است.',

            'password.required' => 'برای مدیر کل جدید رمز عبور تعیین کنید.',
            'password.min' => 'رمز عبور حداقل ۸ کاراکتر باشد.',
            'password.max' => 'رمز عبور حداکثر ۲۵۵ کاراکتر است.',
            'password.confirmed' => 'تکرار رمز عبور با رمز عبور یکسان نیست.',

            'is_active.boolean' => 'وضعیت فعال بودن حساب معتبر نیست.',
        ];
    }
}
