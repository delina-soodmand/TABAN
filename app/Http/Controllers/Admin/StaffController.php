<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\InteractsWithAdminPanel;
use App\Http\Controllers\Controller;
use App\Models\Role;
use App\Models\StaffUser;
use App\Support\PersianDigits;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Staff accounts, their roles among the 7 clinic roles, and is_active.
 *
 * The 7 role names come from database/seeders/RoleSeeder.php:
 *   admin, clinic_manager, receptionist, technician, doctor, accountant, content_editor
 *
 * Safety rules (server side, not only hidden buttons):
 *   - The signed-in staff member cannot deactivate their own account.
 *   - The signed-in staff member cannot remove the "admin" role from their own account.
 *   - The last active staff member holding the "admin" role can neither be
 *     deactivated nor have "admin" stripped, so the clinic can never lock
 *     itself out of the panel.
 */
class StaffController extends Controller
{
    use InteractsWithAdminPanel;

    /** @var array<int, string> */
    private const ROLE_NAMES = [
        'admin',
        'clinic_manager',
        'receptionist',
        'technician',
        'doctor',
        'accountant',
        'content_editor',
    ];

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

        return view('admin.pages.staff.index', array_merge([
            'staffMembers' => $staffMembers,
            'roles' => $roles,
            'roleNames' => self::ROLE_NAMES,
            'currentStaffId' => $currentStaffId,
            'search' => $search,
            'roleFilter' => $role,
            'state' => $state,
        ], $this->adminLayoutData()));
    }

    /**
     * PATCH /admin/staff/{staffUser}/roles
     * Syncs the staff member's roles to the submitted subset of the 7 roles.
     */
    public function updateRoles(Request $request, StaffUser $staffUser): RedirectResponse
    {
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

        $currentStaffId = (int) auth('staff')->id();

        if ($staffUser->id === $currentStaffId && ! in_array('admin', $submittedNames, true)) {
            return back()->with('error', 'نمی‌توانید نقش admin را از حساب خودتان بردارید؛ در غیر این صورت دسترسی خودتان به پنل قطع می‌شود.');
        }

        $hadAdmin = $staffUser->roles()->where('roles.name', 'admin')->exists();
        $keepsAdmin = in_array('admin', $submittedNames, true);

        if ($hadAdmin && ! $keepsAdmin && $this->isLastActiveAdmin($staffUser)) {
            return back()->with('error', 'این حساب تنها مدیر کل فعال سامانه است؛ ابتدا حساب مدیر کل دیگری بسازید یا آن را فعال کنید.');
        }

        $oldNames = $staffUser->roles()->pluck('roles.name')->all();

        $roleIds = Role::query()
            ->whereIn('name', $submittedNames)
            ->pluck('id')
            ->all();

        if ($roleIds === []) {
            return back()->with('error', 'هیچ‌کدام از نقش‌های انتخاب‌شده در جدول نقش‌ها پیدا نشد. سیدرهای نقش را اجرا کن.');
        }

        $staffUser->roles()->sync($roleIds);
        $staffUser->unsetRelation('roles');

        $this->writeAuditLog(
            $request,
            'staff.roles_updated',
            $staffUser,
            null,
            ['roles' => array_values($oldNames)],
            ['staff_user_id' => (int) $staffUser->id, 'roles' => $submittedNames],
        );

        return back()->with('success', 'نقش‌های «' . $staffUser->name . '» به‌روزرسانی شد.');
    }

    /**
     * PATCH /admin/staff/{staffUser}/toggle-active
     */
    public function toggleActive(Request $request, StaffUser $staffUser): RedirectResponse
    {
        $currentStaffId = (int) auth('staff')->id();

        if ($staffUser->id === $currentStaffId) {
            return back()->with('error', 'نمی‌توانید حساب پرسنلی خودتان را غیرفعال کنید.');
        }

        $old = (bool) $staffUser->is_active;

        if ($old && $this->isLastActiveAdmin($staffUser)) {
            return back()->with('error', 'این حساب تنها مدیر کل فعال سامانه است؛ غیرفعال کردن آن پنل را قفل می‌کند.');
        }

        $staffUser->is_active = ! $old;
        $staffUser->save();

        $this->writeAuditLog(
            $request,
            'staff.active_toggled',
            $staffUser,
            null,
            ['is_active' => $old],
            ['staff_user_id' => (int) $staffUser->id, 'is_active' => (bool) $staffUser->is_active],
        );

        return back()->with('success', $staffUser->is_active
            ? 'حساب «' . $staffUser->name . '» فعال شد.'
            : 'حساب «' . $staffUser->name . '» غیرفعال شد.');
    }

    /**
     * True when $staffUser is an active admin and NO other active admin exists.
     */
    private function isLastActiveAdmin(StaffUser $staffUser): bool
    {
        $isActiveAdmin = (bool) $staffUser->is_active
            && $staffUser->roles()->where('roles.name', 'admin')->exists();

        if (! $isActiveAdmin) {
            return false;
        }

        $otherActiveAdmins = StaffUser::query()
            ->where('id', '!=', $staffUser->id)
            ->where('is_active', true)
            ->whereHas('roles', static fn (EloquentBuilder $q) => $q->where('roles.name', 'admin'))
            ->count();

        return $otherActiveAdmins === 0;
    }
}
