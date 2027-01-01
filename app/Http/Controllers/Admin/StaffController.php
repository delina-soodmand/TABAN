<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\InteractsWithAdminPanel;
use App\Http\Controllers\Controller;
use App\Models\Role;
use App\Models\StaffUser;
use App\Services\Auth\StaffRoleException;
use App\Services\Auth\StaffRoleManagementService;
use App\Support\PersianDigits;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Staff accounts, their roles among the 7 clinic roles, and is_active.
 *
 * The 7 role names come from database/seeders/RoleSeeder.php:
 *   admin, clinic_manager, receptionist, technician, doctor, accountant, content_editor
 *
 * Every sensitive check + mutation (role sync, activation, profile update, audit)
 * is delegated to App\Services\Auth\StaffRoleManagementService, which runs it in
 * ONE DB::transaction() behind the locked `admin` role row (v2 Hardening O-01..O-04):
 *   - The signed-in staff member cannot deactivate their own account.
 *   - The signed-in staff member cannot remove the "admin" role from their own account.
 *   - The last active staff member holding the "admin" role can neither be
 *     deactivated nor have "admin" stripped, so the clinic can never lock
 *     itself out of the panel — even under concurrent Super Admin requests.
 *   - Initial / updated roles[] are only assigned when the acting staff member
 *     has the "roles.manage" permission.
 *   - Privilege-escalation guard: a non-admin staff member (e.g. clinic_manager
 *     holding staff.manage / roles.manage) can NEVER edit, reset the password of,
 *     deactivate, change the roles of, or demote a StaffUser who holds the
 *     "admin" role, and can NEVER assign the "admin" role to any account.
 *     Only a signed-in staff member who themselves holds "admin" may do so.
 *   - Passwords are never written to audit_logs (redacted as "[REDACTED]").
 */
class StaffController extends Controller
{
    use InteractsWithAdminPanel;

    /** @var array<int, string> */
    private const ROLE_NAMES = StaffRoleManagementService::ROLE_NAMES;

    public function __construct(private readonly StaffRoleManagementService $staffRoles)
    {
    }

    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));
        $role = trim((string) $request->query('role', ''));
        $state = trim((string) $request->query('state', ''));

        if (! in_array($role, self::ROLE_NAMES, true)) {
            $role = '';
        }

        if (! in_array($state, ['active', 'inactive'], true)) {
            $state = '';
        }

        $query = StaffUser::query()->with('roles');

        if ($role !== '') {
            $query->whereHas('roles', static fn (EloquentBuilder $q) => $q->where('roles.name', $role));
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
                    ->orWhere('phone', 'like', $like)
                    ->orWhere('email', 'like', $like);
            });
        }

        $staffMembers = $query
            ->orderBy('name')
            ->paginate(20)
            ->withQueryString();

        $roles = Role::query()
            ->with('permissions')
            ->whereIn('name', self::ROLE_NAMES)
            ->orderBy('id')
            ->get();

        $currentStaffId = (int) auth('staff')->id();

        $viewer = auth('staff')->user();
        $canManageStaff = $viewer instanceof StaffUser && $viewer->hasPermission('staff.manage');
        $viewerIsAdmin = $this->staffRoles->isSuperAdmin($viewer instanceof StaffUser ? $viewer : null);

        return view('admin.pages.staff.index', array_merge([
            'staffMembers' => $staffMembers,
            'roles' => $roles,
            'roleNames' => self::ROLE_NAMES,
            'currentStaffId' => $currentStaffId,
            'canManageStaff' => $canManageStaff,
            'viewerIsAdmin' => $viewerIsAdmin,
            'search' => $search,
            'roleFilter' => $role,
            'state' => $state,
        ], $this->adminLayoutData()));
    }

    /**
     * GET /admin/staff/create
     */
    public function create(): View
    {
        $roles = Role::query()
            ->with('permissions')
            ->whereIn('name', self::ROLE_NAMES)
            ->orderBy('id')
            ->get();

        $canManageRoles = $this->currentStaffCanManageRoles();

        return view('admin.pages.staff.create', array_merge([
            'staffMember' => new StaffUser(['is_active' => true]),
            'roles' => $roles,
            'roleNames' => self::ROLE_NAMES,
            'memberRoleNames' => [],
            'canManageRoles' => $canManageRoles,
            'viewerIsAdmin' => $this->currentStaffIsSuperAdmin(),
            'isEdit' => false,
            'action' => route('admin.staff.store'),
            'method' => 'POST',
        ], $this->adminLayoutData()));
    }

    /**
     * POST /admin/staff
     */
    public function store(Request $request): RedirectResponse
    {
        $actor = $this->currentStaffActor();
        $canManageRoles = $this->currentStaffCanManageRoles();

        $data = $this->normalizedStaffData($request);

        $passwordRaw = $request->input('password');
        $confirmationRaw = $request->input('password_confirmation');

        $data['password'] = is_string($passwordRaw) ? $passwordRaw : '';
        $data['password_confirmation'] = is_string($confirmationRaw) ? $confirmationRaw : '';

        $rules = [
            'name' => ['required', 'string', 'min:2', 'max:190'],
            'phone' => ['required', 'string', 'ir_mobile:zero', Rule::unique('staff_users', 'phone')],
            'email' => ['nullable', 'email', 'max:190', Rule::unique('staff_users', 'email')],
            'password' => ['required', 'string', 'min:8', 'max:255', 'confirmed'],
            'is_active' => ['nullable', 'boolean'],
        ];

        if ($canManageRoles) {
            $rules['roles'] = ['required', 'array', 'min:1', 'max:7'];
            $rules['roles.*'] = ['required', 'string', 'distinct', Rule::in(self::ROLE_NAMES)];
        }

        $validated = Validator::make($data, $rules, $this->validationMessages())->validate();

        $submittedRoleNames = null;

        if ($canManageRoles) {
            /** @var array<int, string> $submittedNames */
            $submittedNames = array_values(array_unique(array_map('strval', $validated['roles'])));
            $submittedRoleNames = $submittedNames;
        }

        try {
            $result = $this->staffRoles->createStaff(
                $actor,
                [
                    'name' => (string) $validated['name'],
                    'phone' => (string) $validated['phone'],
                    'email' => $validated['email'] ?? null,
                    'is_active' => (bool) ($validated['is_active'] ?? true),
                    'password' => (string) $data['password'],
                ],
                $submittedRoleNames,
                $request,
            );
        } catch (StaffRoleException $exception) {
            return back()->withInput()->with('error', $exception->getMessage());
        }

        $staffUser = $result['staff'];
        $assignedRoleNames = $result['roles'];

        $message = 'حساب پرسنلی «' . $staffUser->name . '» ساخته شد.';

        if (! $canManageRoles) {
            $message .= ' نقش‌ها تعیین نشدند؛ برای تعیین نقش به مجوز «مدیریت نقش‌ها» (roles.manage) نیاز است.';
        } elseif ($submittedRoleNames === []) {
            $message .= ' هیچ نقشی برای این حساب ثبت نشد.';
        } elseif ($assignedRoleNames === []) {
            $message .= ' هیچ نقشی برای این حساب ثبت نشد.';
        }

        return redirect()
            ->route('admin.staff.index')
            ->with('success', $message);
    }

    /**
     * GET /admin/staff/{staffUser}/edit
     */
    public function edit(StaffUser $staffUser): View
    {
        // Privilege-escalation guard: a non-admin can never open an admin account.
        if (! $this->currentStaffIsSuperAdmin() && $this->staffRoles->hasAdminRole($staffUser)) {
            abort(403, 'فقط مدیر کل می‌تواند حساب‌های دارای نقش admin را ویرایش کند.');
        }

        $staffUser->load('roles');

        $roles = Role::query()
            ->with('permissions')
            ->whereIn('name', self::ROLE_NAMES)
            ->orderBy('id')
            ->get();

        $canManageRoles = $this->currentStaffCanManageRoles();

        return view('admin.pages.staff.edit', array_merge([
            'staffMember' => $staffUser,
            'roles' => $roles,
            'roleNames' => self::ROLE_NAMES,
            'memberRoleNames' => $staffUser->roles->pluck('name')->all(),
            'canManageRoles' => $canManageRoles,
            'viewerIsAdmin' => $this->currentStaffIsSuperAdmin(),
            'currentStaffId' => (int) auth('staff')->id(),
            'isEdit' => true,
            'action' => route('admin.staff.update', $staffUser),
            'method' => 'PATCH',
        ], $this->adminLayoutData()));
    }

    /**
     * PATCH /admin/staff/{staffUser}
     * Updates name/phone/email/is_active, resets the password only when a new one
     * is filled, and syncs roles[] only when the caller can manage roles.
     * All guard checks + writes happen atomically in StaffRoleManagementService.
     */
    public function update(Request $request, StaffUser $staffUser): RedirectResponse
    {
        $actor = $this->currentStaffActor();
        $canManageRoles = $this->currentStaffCanManageRoles();

        // Shared guard (O-04): a non-admin can never edit or reset the password of
        // an account holding the "admin" role.
        try {
            $this->staffRoles->assertCanActOnTarget(
                $actor,
                $staffUser,
                'فقط مدیر کل می‌تواند حساب‌های دارای نقش admin را ویرایش یا رمز عبورشان را تغییر دهد.',
            );
        } catch (StaffRoleException $exception) {
            return back()->withInput()->with('error', $exception->getMessage());
        }

        $data = $this->normalizedStaffData($request);

        $passwordRaw = $request->input('password');
        $confirmationRaw = $request->input('password_confirmation');

        $password = is_string($passwordRaw) ? trim($passwordRaw) : '';
        $confirmation = is_string($confirmationRaw) ? $confirmationRaw : '';

        $data['password'] = $password === '' ? null : $password;
        $data['password_confirmation'] = $password === '' ? null : $confirmation;

        $phoneUnique = Rule::unique('staff_users', 'phone')->ignore($staffUser->id);
        $emailUnique = Rule::unique('staff_users', 'email')->ignore($staffUser->id);

        $rules = [
            'name' => ['required', 'string', 'min:2', 'max:190'],
            'phone' => ['required', 'string', 'ir_mobile:zero', $phoneUnique],
            'email' => ['nullable', 'email', 'max:190', $emailUnique],
            'password' => ['nullable', 'string', 'min:8', 'max:255', 'confirmed'],
            'is_active' => ['nullable', 'boolean'],
        ];

        if ($canManageRoles) {
            $rules['roles'] = ['required', 'array', 'min:1', 'max:7'];
            $rules['roles.*'] = ['required', 'string', 'distinct', Rule::in(self::ROLE_NAMES)];
        }

        $validated = Validator::make($data, $rules, $this->validationMessages())->validate();

        $newActive = (bool) ($validated['is_active'] ?? true);

        $submittedRoleNames = null;

        if ($canManageRoles) {
            /** @var array<int, string> $submittedNames */
            $submittedNames = array_values(array_unique(array_map('strval', $validated['roles'])));
            $submittedRoleNames = $submittedNames;
        }

        try {
            $result = $this->staffRoles->updateStaff(
                $actor,
                $staffUser,
                [
                    'name' => (string) $validated['name'],
                    'phone' => (string) $validated['phone'],
                    'email' => $validated['email'] ?? null,
                    'is_active' => $newActive,
                ],
                $submittedRoleNames,
                $password === '' ? null : $password,
                $request,
            );
        } catch (StaffRoleException $exception) {
            return back()->withInput()->with('error', $exception->getMessage());
        }

        $fresh = $result['staff'];

        return redirect()
            ->route('admin.staff.index')
            ->with('success', $result['password_changed']
                ? 'اطلاعات پرسنل «' . $fresh->name . '» و رمز عبور او به‌روزرسانی شد.'
                : 'اطلاعات پرسنل «' . $fresh->name . '» به‌روزرسانی شد.');
    }

    /**
     * PATCH /admin/staff/{staffUser}/roles
     * Syncs the staff member's roles to the submitted subset of the 7 roles.
     */
    public function updateRoles(Request $request, StaffUser $staffUser): RedirectResponse
    {
        $actor = $this->currentStaffActor();

        $validated = $request->validate([
            'roles' => ['required', 'array', 'min:1', 'max:7'],
            'roles.*' => ['required', 'string', 'distinct', Rule::in(self::ROLE_NAMES)],
        ], [
            'roles.required' => 'حداقل یک نقش برای پرسنل انتخاب کنید.',
            'roles.array' => 'نقش‌های ارسالی معتبر نیستند.',
            'roles.min' => 'حداقل یک نقش برای پرسنل انتخاب کنید.',
            'roles.max' => 'حداکثر ۷ نقش وجود دارد.',
            'roles.*.in' => 'یکی از نقش‌های انتخاب‌شده در فهرست ۷ نقش کلینیک نیست.',
            'roles.*.distinct' => 'نقش‌ها نباید تکراری باشند.',
        ]);

        /** @var array<int, string> $submittedNames */
        $submittedNames = array_values(array_unique(array_map('strval', $validated['roles'])));

        try {
            $result = $this->staffRoles->updateRoles($actor, $staffUser, $submittedNames, $request);
        } catch (StaffRoleException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return back()->with('success', 'نقش‌های «' . $result['staff']->name . '» به‌روزرسانی شد.');
    }

    /**
     * PATCH /admin/staff/{staffUser}/toggle-active
     */
    public function toggleActive(Request $request, StaffUser $staffUser): RedirectResponse
    {
        $actor = $this->currentStaffActor();

        try {
            $result = $this->staffRoles->toggleActive($actor, $staffUser, $request);
        } catch (StaffRoleException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return back()->with('success', $result['new']
            ? 'حساب «' . $result['staff']->name . '» فعال شد.'
            : 'حساب «' . $result['staff']->name . '» غیرفعال شد.');
    }

    /**
     * The signed-in staff user (routes are already behind auth:staff).
     */
    private function currentStaffActor(): StaffUser
    {
        $viewer = auth('staff')->user();

        if (! $viewer instanceof StaffUser) {
            abort(403, 'برای این عملیات باید با حساب پرسنل وارد شوید.');
        }

        return $viewer;
    }

    /**
     * Does the signed-in staff member hold the "roles.manage" permission?
     * Initial / updated roles[] are only assigned when this is true.
     */
    private function currentStaffCanManageRoles(): bool
    {
        $viewer = auth('staff')->user();

        return $viewer instanceof StaffUser && $viewer->hasPermission('roles.manage');
    }

    /**
     * Is the signed-in staff member an active Super Admin (role: admin)?
     * Only Super Admins may touch admin accounts or assign the admin role.
     */
    private function currentStaffIsSuperAdmin(): bool
    {
        $viewer = auth('staff')->user();

        return $this->staffRoles->isSuperAdmin($viewer instanceof StaffUser ? $viewer : null);
    }

    /**
     * Normalise Persian text, phone, email and boolean fields BEFORE validation
     * so ir_mobile:zero receives clean Latin input.
     *
     * @return array<string, mixed>
     */
    private function normalizedStaffData(Request $request): array
    {
        $email = trim((string) $request->input('email', ''));

        return [
            'name' => PersianDigits::normalizePersianText((string) $request->input('name', '')),
            'phone' => PersianDigits::normalizePhone((string) $request->input('phone', '')),
            'email' => $email === '' ? null : strtolower($email),
            'is_active' => $request->has('is_active')
                ? filter_var($request->input('is_active'), FILTER_VALIDATE_BOOLEAN)
                : true,
            'roles' => $request->input('roles'),
        ];
    }

    /**
     * @return array<string, string>
     */
    private function validationMessages(): array
    {
        return [
            'name.required' => 'نام و نام خانوادگی پرسنل را بنویسید.',
            'name.min' => 'نام پرسنل حداقل ۲ حرف باشد.',
            'name.max' => 'نام پرسنل حداکثر ۱۹۰ حرف است.',

            'phone.required' => 'شماره موبایل پرسنل الزامی است.',
            'phone.ir_mobile' => 'شماره موبایل باید ۱۱ رقم و با ۰۹ شروع شود (مثلاً 09121234567 یا ۰۹۱۲۱۲۳۴۵۶۷).',
            'phone.unique' => 'این شماره موبایل قبلاً برای حساب پرسنلی دیگری ثبت شده است.',

            'email.email' => 'ایمیل وارد شده معتبر نیست.',
            'email.max' => 'ایمیل حداکثر ۱۹۰ کاراکتر است.',
            'email.unique' => 'این ایمیل قبلاً برای حساب پرسنلی دیگری ثبت شده است.',

            'password.required' => 'برای پرسنل جدید رمز عبور تعیین کنید.',
            'password.min' => 'رمز عبور حداقل ۸ کاراکتر باشد.',
            'password.max' => 'رمز عبور حداکثر ۲۵۵ کاراکتر است.',
            'password.confirmed' => 'تکرار رمز عبور با رمز عبور یکسان نیست.',

            'is_active.boolean' => 'وضعیت فعال بودن حساب معتبر نیست.',

            'roles.required' => 'حداقل یک نقش برای پرسنل انتخاب کنید.',
            'roles.array' => 'نقش‌های ارسالی معتبر نیستند.',
            'roles.min' => 'حداقل یک نقش برای پرسنل انتخاب کنید.',
            'roles.max' => 'حداکثر ۷ نقش وجود دارد.',
            'roles.*.in' => 'یکی از نقش‌های انتخاب‌شده در فهرست ۷ نقش کلینیک نیست.',
            'roles.*.distinct' => 'نقش‌ها نباید تکراری باشند.',
        ];
    }
}
