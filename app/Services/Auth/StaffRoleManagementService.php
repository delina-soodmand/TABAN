<?php

namespace App\Services\Auth;

use App\Models\AuditLog;
use App\Models\Permission;
use App\Models\Role;
use App\Models\StaffUser;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Single, atomic source of truth for staff roles, activation and Super Admin powers
 * (TABAN v2 Hardening — Track 3: O-01, O-02, O-03, O-04).
 *
 * Concurrency model (MySQL/InnoDB; SQLite ignores FOR UPDATE but keeps the logic):
 *   EVERY sensitive mutation starts its DB::transaction() by locking the shared
 *   `admin` role row:  Role::where('name', 'admin')->lockForUpdate()->first()
 *   That single row is the global mutex for "who is an active Super Admin".
 *   Inside the same transaction we then lock the target staff row, re-check the
 *   last-active-admin rule and the privilege-escalation rule against the FRESH
 *   rows, perform the mutation (sync roles / flip is_active / save profile) and
 *   write the AuditLog row — all in ONE transaction.
 *
 *   Result: two concurrent Super Admins can no longer demote/deactivate each
 *   other leaving the clinic with zero active admins (O-01), role sync + audit
 *   can no longer be split apart (O-02), toggle-active is no longer check-then-act
 *   on a stale model (O-03), and both controllers share the same guard checks (O-04).
 *
 * Safety rules preserved from the original controllers:
 *   - Only an ACTIVE staff user holding the `admin` role is a Super Admin.
 *   - A non-admin (e.g. clinic_manager with staff.manage / roles.manage) can never
 *     edit, reset the password of, activate/deactivate, promote, demote or change the
 *     roles of an account holding `admin`, and can never assign or remove `admin`.
 *   - Nobody can deactivate their own account or strip `admin` from themselves.
 *   - The LAST active Super Admin can neither be deactivated nor demoted.
 *   - The `admin` role-permission matrix is locked (admin always has every permission).
 *   - Passwords are never written to audit_logs (redacted as "[REDACTED]").
 */
class StaffRoleManagementService
{
    public const ADMIN_ROLE = 'admin';

    /** @var array<int, string> The 7 clinic roles seeded by RoleSeeder. */
    public const ROLE_NAMES = [
        'admin',
        'clinic_manager',
        'receptionist',
        'technician',
        'doctor',
        'accountant',
        'content_editor',
    ];

    // ---------------------------------------------------------------------
    // Identity / guard checks
    // ---------------------------------------------------------------------

    /**
     * Is the given staff user an ACTIVE Super Admin (role: admin)?
     */
    public function isSuperAdmin(?StaffUser $user): bool
    {
        return $user instanceof StaffUser
            && (bool) $user->is_active
            && $this->hasAdminRole($user);
    }

    /**
     * Does the given StaffUser hold the "admin" role (active or not)?
     * Always queries the pivot table so a stale loaded relation can never lie.
     */
    public function hasAdminRole(StaffUser $user): bool
    {
        return $user->roles()->where('roles.name', self::ADMIN_ROLE)->exists();
    }

    /**
     * Shared guard (O-04): a non-Super-Admin may never touch an account that holds
     * the "admin" role. Throws StaffRoleException with the given Persian message.
     */
    public function assertCanActOnTarget(StaffUser $actor, StaffUser $target, string $message): void
    {
        if (! $this->isSuperAdmin($actor) && $this->hasAdminRole($target)) {
            throw new StaffRoleException($message);
        }
    }

    /**
     * Re-reads the acting user inside the transaction so a stale session model can
     * never keep Super Admin powers after being demoted/deactivated concurrently.
     */
    private function freshActor(StaffUser $actor): ?StaffUser
    {
        return StaffUser::query()->find((int) $actor->id);
    }

    /**
     * Super Admin-only operations refuse a caller whose Super Admin role/activation
     * was revoked by a concurrent request (re-checked under the admin-role lock).
     */
    private function assertActorIsSuperAdmin(StaffUser $actor): void
    {
        if (! $this->isSuperAdmin($this->freshActor($actor))) {
            throw new StaffRoleException('این بخش فقط برای مدیر کل (Super Admin) در دسترس است.');
        }
    }

    // ---------------------------------------------------------------------
    // Locks (call ONLY inside DB::transaction)
    // ---------------------------------------------------------------------

    /**
     * Locks the shared `admin` role row — the global mutex that serializes every
     * Super Admin / role / activation mutation. MUST be called inside DB::transaction().
     */
    public function lockAdminRole(): ?Role
    {
        /** @var Role|null $role */
        $role = Role::query()
            ->where('name', self::ADMIN_ROLE)
            ->lockForUpdate()
            ->first();

        return $role;
    }

    /**
     * Locks one staff row for update. MUST be called inside DB::transaction().
     */
    public function lockStaffUser(int $staffId): StaffUser
    {
        /** @var StaffUser $staff */
        $staff = StaffUser::query()
            ->whereKey($staffId)
            ->lockForUpdate()
            ->firstOrFail();

        return $staff;
    }

    /**
     * True when $target is an active admin and NO OTHER active admin exists.
     * MUST be called inside the transaction AFTER lockAdminRole() + lockStaffUser().
     */
    public function isLastActiveAdmin(StaffUser $target): bool
    {
        $isActiveAdmin = (bool) $target->is_active && $this->hasAdminRole($target);

        if (! $isActiveAdmin) {
            return false;
        }

        $otherActiveAdmins = StaffUser::query()
            ->where('id', '!=', $target->id)
            ->where('is_active', true)
            ->whereHas('roles', static fn (EloquentBuilder $q) => $q->where('roles.name', self::ADMIN_ROLE))
            ->count();

        return $otherActiveAdmins === 0;
    }

    // ---------------------------------------------------------------------
    // Mutations (one transaction each: lock → check → mutate → audit)
    // ---------------------------------------------------------------------

    /**
     * Creates a staff account (and optionally assigns roles) atomically.
     *
     * @param  array{name: string, phone: string, email: string|null, is_active: bool, password: string}  $attributes
     * @param  array<int, string>|null  $submittedRoleNames  null = caller cannot manage roles
     * @return array{staff: StaffUser, roles: array<int, string>}
     */
    public function createStaff(
        StaffUser $actor,
        array $attributes,
        ?array $submittedRoleNames,
        ?Request $request = null,
    ): array {
        $applyRoles = $submittedRoleNames !== null;
        $roleNames = [];

        if ($applyRoles) {
            $roleNames = $this->normalizeRoleNames($submittedRoleNames);

            if (! $this->isSuperAdmin($actor) && in_array(self::ADMIN_ROLE, $roleNames, true)) {
                throw new StaffRoleException('فقط مدیر کل می‌تواند نقش admin را به حساب جدید اختصاص دهد.');
            }
        }

        return DB::transaction(function () use ($actor, $attributes, $applyRoles, $roleNames, $request): array {
            $this->lockAdminRole();

            $roleIds = $applyRoles ? $this->resolveRoleIds($roleNames) : [];

            $staffUser = new StaffUser();
            $staffUser->name = (string) $attributes['name'];
            $staffUser->phone = (string) $attributes['phone'];
            $staffUser->email = $attributes['email'] ?? null;
            $staffUser->password = (string) $attributes['password']; // hashed by the model's "hashed" cast
            $staffUser->is_active = (bool) ($attributes['is_active'] ?? true);
            $staffUser->save();

            $assignedRoleNames = [];

            if ($applyRoles && $roleIds !== []) {
                $staffUser->roles()->sync($roleIds);
                $staffUser->unsetRelation('roles');
                $assignedRoleNames = $this->roleNamesForIds($roleIds);
            }

            $this->writeAudit($request, (int) $actor->id, 'staff.created', $staffUser, [], [
                'staff_user_id' => (int) $staffUser->id,
                'name' => $staffUser->name,
                'phone' => $staffUser->phone,
                'email' => $staffUser->email,
                'is_active' => (bool) $staffUser->is_active,
                'roles' => $assignedRoleNames,
                'password' => '[REDACTED]',
            ]);

            return ['staff' => $staffUser, 'roles' => $assignedRoleNames];
        });
    }

    /**
     * Creates a brand-new Super Admin account atomically (RoleAccessController::storeAdmin).
     *
     * @param  array{name: string, phone: string, email: string|null, password: string, is_active: bool}  $attributes
     */
    public function createSuperAdmin(StaffUser $actor, array $attributes, ?Request $request = null): StaffUser
    {
        return DB::transaction(function () use ($actor, $attributes, $request): StaffUser {
            $adminRole = $this->lockAdminRole();
            $this->assertActorIsSuperAdmin($actor);

            if (! $adminRole) {
                throw new StaffRoleException('نقش admin در جدول نقش‌ها پیدا نشد. سیدرهای RoleSeeder و PermissionSeeder را اجرا کنید.');
            }

            $staffUser = new StaffUser();
            $staffUser->name = (string) $attributes['name'];
            $staffUser->phone = (string) $attributes['phone'];
            $staffUser->email = $attributes['email'] ?? null;
            $staffUser->password = (string) $attributes['password']; // hashed by the model's "hashed" cast
            $staffUser->is_active = (bool) ($attributes['is_active'] ?? true);
            $staffUser->save();

            $staffUser->roles()->sync([(int) $adminRole->id]);
            $staffUser->unsetRelation('roles');

            $this->writeAudit($request, (int) $actor->id, 'roles.admin_created', $staffUser, [], [
                'staff_user_id' => (int) $staffUser->id,
                'name' => $staffUser->name,
                'phone' => $staffUser->phone,
                'email' => $staffUser->email,
                'is_active' => (bool) $staffUser->is_active,
                'roles' => [self::ADMIN_ROLE],
                'password' => '[REDACTED]',
            ]);

            return $staffUser;
        });
    }

    /**
     * Updates one staff profile, activation flag, optional password and optional roles
     * in ONE transaction (StaffController::update — O-02 / O-04).
     *
     * @param  array{name: string, phone: string, email: string|null, is_active: bool}  $attributes
     * @param  array<int, string>|null  $submittedRoleNames  null = caller cannot manage roles (keep current roles)
     * @return array{staff: StaffUser, password_changed: bool, old_roles: array<int, string>, new_roles: array<int, string>}
     */
    public function updateStaff(
        StaffUser $actor,
        StaffUser $target,
        array $attributes,
        ?array $submittedRoleNames,
        ?string $newPassword = null,
        ?Request $request = null,
    ): array {
        $applyRoles = $submittedRoleNames !== null;

        $roleNames = [];
        if ($applyRoles) {
            $roleNames = $this->normalizeRoleNames($submittedRoleNames);
        }

        return DB::transaction(function () use ($actor, $target, $attributes, $applyRoles, $roleNames, $newPassword, $request): array {
            $this->lockAdminRole();
            $locked = $this->lockStaffUser((int) $target->id);

            $actorIsSuper = $this->isSuperAdmin($this->freshActor($actor));
            $targetIsAdmin = $this->hasAdminRole($locked);

            // Privilege-escalation guard: a non-admin can never edit or reset the
            // password of an account holding the "admin" role.
            if (! $actorIsSuper && $targetIsAdmin) {
                throw new StaffRoleException('فقط مدیر کل می‌تواند حساب‌های دارای نقش admin را ویرایش یا رمز عبورشان را تغییر دهد.');
            }

            $newActive = (bool) ($attributes['is_active'] ?? true);
            $oldActive = (bool) $locked->is_active;

            if ((int) $locked->id === (int) $actor->id && ! $newActive) {
                throw new StaffRoleException('نمی‌توانید حساب پرسنلی خودتان را غیرفعال کنید.');
            }

            if ($oldActive && ! $newActive && $this->isLastActiveAdmin($locked)) {
                throw new StaffRoleException('این حساب تنها مدیر کل فعال سامانه است؛ غیرفعال کردن آن پنل را قفل می‌کند.');
            }

            $oldRoleNames = array_values($locked->roles()->pluck('roles.name')->all());
            $roleIds = [];

            if ($applyRoles) {
                $wantsAdmin = in_array(self::ADMIN_ROLE, $roleNames, true);

                // Privilege-escalation guard: only a Super Admin may grant "admin".
                if (! $actorIsSuper && $wantsAdmin) {
                    throw new StaffRoleException('فقط مدیر کل می‌تواند نقش admin را به حساب‌ها اختصاص دهد یا از آن‌ها بردارد.');
                }

                if ((int) $locked->id === (int) $actor->id && ! $wantsAdmin) {
                    throw new StaffRoleException('نمی‌توانید نقش admin را از حساب خودتان بردارید؛ در غیر این صورت دسترسی خودتان به پنل قطع می‌شود.');
                }

                if ($targetIsAdmin && ! $wantsAdmin && $this->isLastActiveAdmin($locked)) {
                    throw new StaffRoleException('این حساب تنها مدیر کل فعال سامانه است؛ ابتدا حساب مدیر کل دیگری بسازید یا آن را فعال کنید.');
                }

                $roleIds = $this->resolveRoleIds($roleNames);
            }

            $oldValues = [
                'name' => $locked->name,
                'phone' => $locked->phone,
                'email' => $locked->email,
                'is_active' => $oldActive,
                'roles' => $oldRoleNames,
            ];

            $locked->name = (string) $attributes['name'];
            $locked->phone = (string) $attributes['phone'];
            $locked->email = $attributes['email'] ?? null;
            $locked->is_active = $newActive;

            $passwordChanged = $newPassword !== null && $newPassword !== '';

            if ($passwordChanged) {
                $locked->password = (string) $newPassword; // hashed by the model's "hashed" cast
            }

            $locked->save();

            if ($applyRoles) {
                $locked->roles()->sync($roleIds);
                $locked->unsetRelation('roles');
            }

            $newRoleNames = $applyRoles ? $roleNames : $oldRoleNames;

            $newValues = [
                'staff_user_id' => (int) $locked->id,
                'name' => $locked->name,
                'phone' => $locked->phone,
                'email' => $locked->email,
                'is_active' => (bool) $locked->is_active,
                'roles' => $newRoleNames,
                'password_changed' => $passwordChanged,
            ];

            if ($passwordChanged) {
                $newValues['password'] = '[REDACTED]';
            }

            $this->writeAudit($request, (int) $actor->id, 'staff.updated', $locked, $oldValues, $newValues);

            return [
                'staff' => $locked,
                'password_changed' => $passwordChanged,
                'old_roles' => $oldRoleNames,
                'new_roles' => $newRoleNames,
            ];
        });
    }

    /**
     * Syncs a staff member's roles atomically (StaffController::updateRoles — O-02).
     *
     * @param  array<int, string>  $submittedRoleNames
     * @return array{staff: StaffUser, old_roles: array<int, string>, new_roles: array<int, string>}
     */
    public function updateRoles(
        StaffUser $actor,
        StaffUser $target,
        array $submittedRoleNames,
        ?Request $request = null,
    ): array {
        $roleNames = $this->normalizeRoleNames($submittedRoleNames);

        return DB::transaction(function () use ($actor, $target, $roleNames, $request): array {
            $this->lockAdminRole();
            $locked = $this->lockStaffUser((int) $target->id);

            $actorIsSuper = $this->isSuperAdmin($this->freshActor($actor));
            $targetIsAdmin = $this->hasAdminRole($locked);
            $wantsAdmin = in_array(self::ADMIN_ROLE, $roleNames, true);

            // Privilege-escalation guard: a non-admin can never change roles of an
            // account holding the "admin" role, nor grant/remove "admin".
            if (! $actorIsSuper && ($targetIsAdmin || $wantsAdmin)) {
                throw new StaffRoleException('فقط مدیر کل می‌تواند نقش‌های حساب‌های دارای نقش admin را تغییر دهد.');
            }

            if ((int) $locked->id === (int) $actor->id && ! $wantsAdmin) {
                throw new StaffRoleException('نمی‌توانید نقش admin را از حساب خودتان بردارید؛ در غیر این صورت دسترسی خودتان به پنل قطع می‌شود.');
            }

            if ($targetIsAdmin && ! $wantsAdmin && $this->isLastActiveAdmin($locked)) {
                throw new StaffRoleException('این حساب تنها مدیر کل فعال سامانه است؛ ابتدا حساب مدیر کل دیگری بسازید یا آن را فعال کنید.');
            }

            $roleIds = $this->resolveRoleIds($roleNames);
            $oldNameList = array_values($locked->roles()->pluck('roles.name')->all());

            $locked->roles()->sync($roleIds);
            $locked->unsetRelation('roles');

            $this->writeAudit(
                $request,
                (int) $actor->id,
                'staff.roles_updated',
                $locked,
                ['roles' => $oldNameList],
                ['staff_user_id' => (int) $locked->id, 'roles' => $roleNames],
            );

            return ['staff' => $locked, 'old_roles' => $oldNameList, 'new_roles' => $roleNames];
        });
    }

    /**
     * Flips is_active atomically (StaffController::toggleActive — O-03).
     *
     * @return array{staff: StaffUser, old: bool, new: bool}
     */
    public function toggleActive(StaffUser $actor, StaffUser $target, ?Request $request = null): array
    {
        return DB::transaction(function () use ($actor, $target, $request): array {
            $this->lockAdminRole();
            $locked = $this->lockStaffUser((int) $target->id);

            if ((int) $locked->id === (int) $actor->id) {
                throw new StaffRoleException('نمی‌توانید حساب پرسنلی خودتان را غیرفعال کنید.');
            }

            // Privilege-escalation guard: a non-admin can never (de)activate an admin.
            if (! $this->isSuperAdmin($this->freshActor($actor)) && $this->hasAdminRole($locked)) {
                throw new StaffRoleException('فقط مدیر کل می‌تواند حساب‌های دارای نقش admin را فعال یا غیرفعال کند.');
            }

            $old = (bool) $locked->is_active;

            if ($old && $this->isLastActiveAdmin($locked)) {
                throw new StaffRoleException('این حساب تنها مدیر کل فعال سامانه است؛ غیرفعال کردن آن پنل را قفل می‌کند.');
            }

            $locked->is_active = ! $old;
            $locked->save();

            $this->writeAudit(
                $request,
                (int) $actor->id,
                'staff.active_toggled',
                $locked,
                ['is_active' => $old],
                ['staff_user_id' => (int) $locked->id, 'is_active' => (bool) $locked->is_active],
            );

            return ['staff' => $locked, 'old' => $old, 'new' => (bool) $locked->is_active];
        });
    }

    /**
     * Attaches the `admin` role to an existing active staff user (keeps their other roles).
     *
     * @return array{staff: StaffUser, old_roles: array<int, string>, new_roles: array<int, string>}
     */
    public function promoteAdmin(StaffUser $actor, StaffUser $target, ?Request $request = null): array
    {
        return DB::transaction(function () use ($actor, $target, $request): array {
            $adminRole = $this->lockAdminRole();
            $this->assertActorIsSuperAdmin($actor);

            if (! $adminRole) {
                throw new StaffRoleException('نقش admin در جدول نقش‌ها پیدا نشد. سیدرهای RoleSeeder و PermissionSeeder را اجرا کنید.');
            }

            $locked = $this->lockStaffUser((int) $target->id);
            $oldRoleNames = array_values($locked->roles()->pluck('roles.name')->all());

            if (in_array(self::ADMIN_ROLE, $oldRoleNames, true)) {
                throw new StaffRoleException('«' . $locked->name . '» از قبل مدیر کل است.');
            }

            if (! $locked->is_active) {
                throw new StaffRoleException('حساب «' . $locked->name . '» غیرفعال است؛ ابتدا آن را فعال کنید یا از فرم «افزودن مدیر کل جدید» استفاده کنید.');
            }

            $locked->roles()->syncWithoutDetaching([(int) $adminRole->id]);
            $locked->unsetRelation('roles');

            $newRoleNames = array_values($locked->roles()->pluck('roles.name')->all());

            $this->writeAudit(
                $request,
                (int) $actor->id,
                'roles.admin_promoted',
                $locked,
                ['staff_user_id' => (int) $locked->id, 'roles' => $oldRoleNames],
                ['staff_user_id' => (int) $locked->id, 'roles' => $newRoleNames],
            );

            return ['staff' => $locked, 'old_roles' => $oldRoleNames, 'new_roles' => $newRoleNames];
        });
    }

    /**
     * Removes ONLY the `admin` role from a staff user. Self-demote and last active
     * admin are refused under the admin-role lock.
     *
     * @return array{staff: StaffUser, old_roles: array<int, string>, new_roles: array<int, string>}
     */
    public function demoteAdmin(StaffUser $actor, StaffUser $target, ?Request $request = null): array
    {
        return DB::transaction(function () use ($actor, $target, $request): array {
            $adminRole = $this->lockAdminRole();
            $this->assertActorIsSuperAdmin($actor);
            $locked = $this->lockStaffUser((int) $target->id);

            if ((int) $locked->id === (int) $actor->id) {
                throw new StaffRoleException('نمی‌توانید نقش مدیر کل را از حساب خودتان بردارید؛ در غیر این صورت دسترسی خودتان به این بخش قطع می‌شود.');
            }

            $oldRoleNames = array_values($locked->roles()->pluck('roles.name')->all());

            if (! in_array(self::ADMIN_ROLE, $oldRoleNames, true)) {
                throw new StaffRoleException('این حساب در حال حاضر نقش مدیر کل ندارد.');
            }

            if ($this->isLastActiveAdmin($locked)) {
                throw new StaffRoleException('این حساب تنها مدیر کل فعال سامانه است؛ ابتدا حساب مدیر کل دیگری بسازید یا آن را فعال کنید.');
            }

            $adminRoleId = $adminRole?->id ?? Role::query()->where('name', self::ADMIN_ROLE)->value('id');

            if ($adminRoleId === null) {
                throw new StaffRoleException('نقش admin در جدول نقش‌ها پیدا نشد.');
            }

            $locked->roles()->detach((int) $adminRoleId);
            $locked->unsetRelation('roles');

            $newRoleNames = array_values($locked->roles()->pluck('roles.name')->all());

            $this->writeAudit(
                $request,
                (int) $actor->id,
                'roles.admin_demoted',
                $locked,
                ['staff_user_id' => (int) $locked->id, 'roles' => $oldRoleNames],
                ['staff_user_id' => (int) $locked->id, 'roles' => $newRoleNames],
            );

            return ['staff' => $locked, 'old_roles' => $oldRoleNames, 'new_roles' => $newRoleNames];
        });
    }

    /**
     * Replaces one role's permission_role rows atomically. The `admin` role matrix is
     * locked forever and can never be limited here.
     *
     * @param  array<int, int|string>  $permissionIds  already validated to exist
     * @return array{role: Role, old: array<int, string>, new: array<int, string>}
     */
    public function updateRolePermissions(
        StaffUser $actor,
        Role $role,
        array $permissionIds,
        ?Request $request = null,
    ): array {
        if ($role->name === self::ADMIN_ROLE) {
            throw new StaffRoleException('نقش مدیر کل (admin) همیشه دسترسی کامل دارد و قابل محدودکردن یا تغییر نیست.');
        }

        $newIds = array_values(array_unique(array_map('intval', $permissionIds)));
        sort($newIds);

        return DB::transaction(function () use ($actor, $role, $newIds, $request): array {
            // Same canonical first lock as every other role mutation.
            $this->lockAdminRole();
            $this->assertActorIsSuperAdmin($actor);

            /** @var Role $lockedRole */
            $lockedRole = Role::query()->whereKey($role->id)->lockForUpdate()->firstOrFail();

            if ($lockedRole->name === self::ADMIN_ROLE) {
                throw new StaffRoleException('نقش مدیر کل (admin) همیشه دسترسی کامل دارد و قابل محدودکردن یا تغییر نیست.');
            }

            $oldNames = $lockedRole->permissions()->orderBy('permissions.id')->pluck('permissions.name')->all();

            $newNames = $newIds === []
                ? []
                : Permission::query()
                    ->whereIn('id', $newIds)
                    ->orderBy('id')
                    ->pluck('name')
                    ->all();

            $lockedRole->permissions()->sync($newIds);
            $lockedRole->unsetRelation('permissions');

            $oldNames = array_values($oldNames);
            $newNames = array_values($newNames);

            $oldValues = [
                'role' => $lockedRole->name,
                'role_label' => $lockedRole->label,
                'permissions' => $oldNames,
                'permissions_count' => count($oldNames),
            ];

            $newValues = [
                'role' => $lockedRole->name,
                'role_label' => $lockedRole->label,
                'permissions' => $newNames,
                'permissions_count' => count($newNames),
                'added' => array_values(array_diff($newNames, $oldNames)),
                'removed' => array_values(array_diff($oldNames, $newNames)),
            ];

            $this->writeAudit($request, (int) $actor->id, 'roles.permissions_updated', $lockedRole, $oldValues, $newValues);

            return ['role' => $lockedRole, 'old' => $oldNames, 'new' => $newNames];
        });
    }

    // ---------------------------------------------------------------------
    // Internals
    // ---------------------------------------------------------------------

    /**
     * @param  array<int, mixed>  $roleNames
     * @return array<int, string>
     */
    private function normalizeRoleNames(array $roleNames): array
    {
        $names = array_values(array_unique(array_map(static fn ($name): string => trim((string) $name), $roleNames)));

        if ($names === []) {
            throw new StaffRoleException('حداقل یک نقش برای پرسنل انتخاب کنید.');
        }

        foreach ($names as $name) {
            if (! in_array($name, self::ROLE_NAMES, true)) {
                throw new StaffRoleException('یکی از نقش‌های انتخاب‌شده در فهرست ۷ نقش کلینیک نیست.');
            }
        }

        return $names;
    }

    /**
     * @param  array<int, string>  $roleNames
     * @return array<int, int>
     */
    private function resolveRoleIds(array $roleNames): array
    {
        $roleIds = Role::query()
            ->whereIn('name', $roleNames)
            ->pluck('id')
            ->map(static fn ($id): int => (int) $id)
            ->all();

        if ($roleIds === []) {
            throw new StaffRoleException('هیچ‌کدام از نقش‌های انتخاب‌شده در جدول نقش‌ها پیدا نشد. سیدرهای نقش را اجرا کن.');
        }

        return array_values($roleIds);
    }

    /**
     * @param  array<int, int>  $roleIds
     * @return array<int, string>
     */
    private function roleNamesForIds(array $roleIds): array
    {
        return Role::query()
            ->whereIn('id', $roleIds)
            ->orderBy('id')
            ->pluck('name')
            ->all();
    }

    /**
     * @param  array<string, mixed>  $oldValues
     * @param  array<string, mixed>  $newValues
     */
    private function writeAudit(
        ?Request $request,
        ?int $staffUserId,
        string $action,
        ?Model $auditable,
        array $oldValues,
        array $newValues,
    ): void {
        $userAgent = $request?->userAgent();

        AuditLog::query()->create([
            'staff_user_id' => $staffUserId,
            'patient_id' => null,
            'action' => $action,
            'auditable_type' => $auditable ? $auditable::class : null,
            'auditable_id' => $auditable?->getKey(),
            'ip_address' => $request?->ip(),
            'user_agent' => $userAgent !== null ? mb_substr((string) $userAgent, 0, 500) : null,
            'old_values' => $oldValues === [] ? null : $oldValues,
            'new_values' => $newValues === [] ? null : $newValues,
        ]);
    }
}
