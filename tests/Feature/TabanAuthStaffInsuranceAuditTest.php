<?php

namespace Tests\Feature;

use App\Enums\AppointmentStatus;
use App\Http\Controllers\Admin\AuditLogController;
use App\Http\Middleware\EnsureSuperAdmin;
use App\Models\Appointment;
use App\Models\AuditLog;
use App\Models\ClinicBranch;
use App\Models\InsuranceCompany;
use App\Models\Patient;
use App\Models\PatientInsurance;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\StaffUser;
use App\Services\Auth\StaffRoleException;
use App\Services\Auth\StaffRoleManagementService;
use App\Support\CsvSanitizer;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use ReflectionMethod;
use Tests\TestCase;

/**
 * TABAN v2 Hardening — Track 3
 * E-01 guard-scoped staff session, O-01..O-04 atomic StaffRoleManagementService,
 * P-01 atomic primary patient insurance, I-04/F-02/F-03 CSV safety & export audit,
 * .env.example SMS block and new Persian audit labels.
 */
class TabanAuthStaffInsuranceAuditTest extends TestCase
{
    use RefreshDatabase;

    private int $phoneSeq = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([RoleSeeder::class, PermissionSeeder::class, RolePermissionSeeder::class]);
    }

    // ---------------------------------------------------------------------
    // Helpers
    // ---------------------------------------------------------------------

    private function makeStaff(string $roleName, array $overrides = []): StaffUser
    {
        $this->phoneSeq++;

        $phone = $overrides['phone'] ?? ('0912' . str_pad((string) (1000000 + $this->phoneSeq), 7, '0', STR_PAD_LEFT));

        $staff = StaffUser::query()->create([
            'name' => $overrides['name'] ?? 'کاربر تست',
            'phone' => $phone,
            'email' => $overrides['email'] ?? null,
            'password' => $overrides['password'] ?? 'Password123!',
            'is_active' => $overrides['is_active'] ?? true,
        ]);

        $role = Role::query()->where('name', $roleName)->firstOrFail();
        $staff->roles()->sync([$role->id]);

        return $staff->fresh();
    }

    private function makePatient(array $overrides = []): Patient
    {
        $this->phoneSeq++;

        $phone = $overrides['phone'] ?? ('0913' . str_pad((string) (2000000 + $this->phoneSeq), 7, '0', STR_PAD_LEFT));

        return Patient::query()->create([
            'first_name' => $overrides['first_name'] ?? 'سارا',
            'last_name' => $overrides['last_name'] ?? 'احمدی',
            'national_code' => $overrides['national_code'] ?? null,
            'is_foreign' => $overrides['is_foreign'] ?? false,
            'passport_number' => $overrides['passport_number'] ?? null,
            'phone' => $phone,
            'gender' => 'female',
        ]);
    }

    private function makeBranchAndService(): array
    {
        $suffix = (string) random_int(10000, 99999);

        $branch = ClinicBranch::query()->create([
            'name' => 'شعبه مرکزی',
            'code' => 'BR-' . $suffix,
            'is_active' => true,
        ]);

        $category = ServiceCategory::query()->create([
            'name' => 'تصویربرداری',
            'slug' => 'imaging-' . $suffix,
            'is_active' => true,
        ]);

        $service = Service::query()->create([
            'service_category_id' => $category->id,
            'code' => 'SRV-' . $suffix,
            'name' => 'MRI',
            'description' => 'تست',
            'duration_minutes' => 30,
            'price' => 1000000,
            'deposit_amount' => 0,
            'online_discount_percent' => null,
            'requires_phone_call' => false,
            'requires_extra_info_form' => false,
            'requires_referral' => false,
            'online_booking_enabled' => true,
            'booking_lead_time_minutes' => 0,
            'cancellation_deadline_hours' => null,
            'is_active' => true,
        ]);

        return [$branch, $service];
    }

    /**
     * @return array<int, array<int, string|null>>
     */
    private function parseCsv(string $content): array
    {
        $content = preg_replace('/^\xEF\xBB\xBF/', '', $content) ?? $content;

        $stream = fopen('php://temp', 'r+');
        fwrite($stream, $content);
        rewind($stream);

        $rows = [];

        while (($row = fgetcsv($stream, 0, ',', '"', '')) !== false) {
            $rows[] = $row;
        }

        fclose($stream);

        return $rows;
    }

    // ---------------------------------------------------------------------
    // E-01 — Guard-scoped staff logout / deactivation keeps patient session
    // ---------------------------------------------------------------------

    public function test_staff_logout_keeps_patient_session_alive_and_does_not_rotate_csrf(): void
    {
        $staff = $this->makeStaff('admin');
        $patient = $this->makePatient();

        $auth = $this->app['auth'];
        $auth->guard('staff')->login($staff);
        $auth->guard('patient')->login($patient);

        session()->put('staff_dummy_flag', 'must-be-forgotten');
        session()->put('patient_unrelated_key', 'must-survive');

        $staffKey = $auth->guard('staff')->getName();
        $patientKey = $auth->guard('patient')->getName();
        $csrfBefore = session()->token();

        $this->assertTrue(session()->has($staffKey));
        $this->assertTrue(session()->has($patientKey));

        $response = $this->post('/admin/logout');

        $response->assertRedirect(route('admin.login'));
        $response->assertSessionHas('success');

        // Staff guard + staff_* keys are gone …
        $this->assertFalse(session()->has($staffKey));
        $this->assertFalse(session()->has('staff_dummy_flag'));

        // … but the patient guard session in the SAME session survives intact.
        $this->assertTrue(session()->has($patientKey));
        $this->assertSame('must-survive', session()->get('patient_unrelated_key'));

        // CSRF token is NOT rotated while a patient session shares this session.
        $this->assertSame($csrfBefore, session()->token());

        $auth->forgetGuards();
        $this->assertFalse($auth->guard('staff')->check());
        $this->assertTrue($auth->guard('patient')->check(), 'Patient guard must stay authenticated after staff logout.');
    }

    public function test_staff_login_regenerates_session_without_clearing_patient_guard(): void
    {
        $staff = $this->makeStaff('admin', ['email' => 'boss@example.com', 'password' => 'CorrectPass123!']);
        $patient = $this->makePatient();

        $auth = $this->app['auth'];
        $auth->guard('patient')->login($patient);

        $patientKey = $auth->guard('patient')->getName();

        $response = $this->post('/admin/login', [
            'login' => 'boss@example.com',
            'password' => 'CorrectPass123!',
        ]);

        $response->assertRedirect(route('admin.dashboard'));
        $this->assertAuthenticatedAs($staff, 'staff');

        $auth->forgetGuards();
        $this->assertTrue($auth->guard('staff')->check());
        $this->assertTrue($auth->guard('patient')->check(), 'Patient guard key must survive session()->regenerate() on staff login.');
        $this->assertTrue(session()->has($patientKey));
    }

    public function test_inactive_staff_middleware_logout_keeps_patient_session_alive(): void
    {
        $inactive = $this->makeStaff('receptionist', ['is_active' => false]);
        $patient = $this->makePatient();

        $auth = $this->app['auth'];
        $auth->guard('staff')->login($inactive);
        $auth->guard('patient')->login($patient);

        session()->put('staff_dummy_flag', 'x');

        $patientKey = $auth->guard('patient')->getName();
        $csrfBefore = session()->token();

        $response = $this->get('/admin/dashboard');

        $response->assertRedirect(route('admin.login'));

        $this->assertFalse(session()->has('staff_dummy_flag'));

        // Patient session + CSRF token stay exactly as they were.
        $this->assertTrue(session()->has($patientKey));
        $this->assertSame($csrfBefore, session()->token());

        $auth->forgetGuards();
        $this->assertFalse($auth->guard('staff')->check());
        $this->assertTrue($auth->guard('patient')->check(), 'Inactive-staff forced logout must not destroy the patient session.');

        $this->assertTrue(
            AuditLog::query()
                ->where('action', 'staff.session_terminated_inactive')
                ->where('staff_user_id', $inactive->id)
                ->exists(),
            'Forced logout of an inactive staff account must be audited.'
        );
    }

    public function test_ensure_super_admin_logout_is_guard_scoped_too(): void
    {
        $inactive = $this->makeStaff('admin', ['is_active' => false]);
        $patient = $this->makePatient();

        $auth = $this->app['auth'];
        $auth->guard('staff')->login($inactive);
        $auth->guard('patient')->login($patient);

        session()->put('staff_dummy_flag', 'x');

        $patientKey = $auth->guard('patient')->getName();
        $csrfBefore = session()->token();

        $request = Request::create('/admin/roles', 'GET');
        $request->setLaravelSession(app('session.store'));

        $response = (new EnsureSuperAdmin())->handle($request, static fn () => response('ok'));

        $this->assertSame(302, $response->getStatusCode());
        $this->assertSame(route('admin.login'), $response->headers->get('Location'));

        $this->assertFalse(session()->has('staff_dummy_flag'));
        $this->assertTrue(session()->has($patientKey));
        $this->assertSame($csrfBefore, session()->token());

        $auth->forgetGuards();
        $this->assertFalse($auth->guard('staff')->check());
        $this->assertTrue($auth->guard('patient')->check());
    }

    // ---------------------------------------------------------------------
    // O-01 / O-02 / O-03 / O-04 — Atomic StaffRoleManagementService
    // ---------------------------------------------------------------------

    public function test_last_active_admin_cannot_be_deactivated_or_demoted_via_any_endpoint(): void
    {
        $admin = $this->makeStaff('admin', ['name' => 'مدیر کل اصلی', 'email' => 'admin@example.com']);

        $this->actingAs($admin, 'staff');

        // 1) toggle-active on self
        $this->from('/admin/staff')
            ->patch('/admin/staff/' . $admin->id . '/toggle-active')
            ->assertRedirect('/admin/staff')
            ->assertSessionHas('error');
        $this->assertTrue((bool) $admin->fresh()->is_active);
        $this->assertTrue($admin->fresh()->hasRole('admin'));

        // 2) role sync self-demote
        $this->from('/admin/staff')
            ->patch('/admin/staff/' . $admin->id . '/roles', ['roles' => ['receptionist']])
            ->assertRedirect('/admin/staff')
            ->assertSessionHas('error');
        $this->assertTrue($admin->fresh()->hasRole('admin'));

        // 3) roles page demote self
        $this->from('/admin/roles')
            ->delete('/admin/roles/admins/' . $admin->id)
            ->assertRedirect('/admin/roles')
            ->assertSessionHas('error');
        $this->assertTrue($admin->fresh()->hasRole('admin'));
        $this->assertFalse(AuditLog::query()->where('action', 'roles.admin_demoted')->exists());

        // 4) staff update form self-deactivate
        $this->from('/admin/staff')
            ->patch('/admin/staff/' . $admin->id, [
                'name' => 'مدیر کل اصلی',
                'phone' => $admin->phone,
                'email' => $admin->email,
                'is_active' => '0',
                'roles' => ['admin'],
            ])
            ->assertRedirect('/admin/staff')
            ->assertSessionHas('error');
        $this->assertTrue((bool) $admin->fresh()->is_active);
        $this->assertTrue($admin->fresh()->hasRole('admin'));

        // Exactly one active Super Admin still exists.
        $this->assertSame(1, StaffUser::query()
            ->where('is_active', true)
            ->whereHas('roles', static fn ($q) => $q->where('roles.name', 'admin'))
            ->count());
    }

    public function test_service_serializes_admin_mutations_with_admin_role_lock_and_blocks_stale_actor(): void
    {
        $service = app(StaffRoleManagementService::class);

        $adminA = $this->makeStaff('admin', ['name' => 'مدیر الف']);
        $adminB = $this->makeStaff('admin', ['name' => 'مدیر ب']);

        // lockAdminRole() returns the shared `admin` role row inside a transaction.
        $lockedRole = DB::transaction(function () use ($service) {
            $role = $service->lockAdminRole();

            $this->assertNotNull($role);
            $this->assertSame('admin', $role->name);

            return $role;
        });
        $this->assertSame('admin', $lockedRole->name);

        // With two active admins, neither is the last active admin.
        $this->assertFalse(DB::transaction(function () use ($service, $adminA) {
            $service->lockAdminRole();
            $locked = $service->lockStaffUser($adminA->id);

            return $service->isLastActiveAdmin($locked);
        }));

        // adminA demotes adminB through the service (audit written in the same transaction).
        $result = $service->demoteAdmin($adminA, $adminB);
        $this->assertSame(['admin'], $result['old_roles']);
        $this->assertSame([], $result['new_roles']);
        $this->assertFalse($adminB->fresh()->hasRole('admin'));
        $this->assertDatabaseHas('audit_logs', ['action' => 'roles.admin_demoted', 'auditable_id' => $adminB->id]);

        // Now adminA is the LAST active admin. A stale adminB model (loaded before the
        // demotion, as happens when two requests race) must NOT be able to demote/deactivate
        // adminA — the service re-reads the actor + last-active-admin under the lock (O-01).
        try {
            $service->demoteAdmin($adminB, $adminA);
            $this->fail('Stale demoted admin must not be able to demote the last active admin.');
        } catch (StaffRoleException $exception) {
            $this->assertStringContainsString('مدیر کل', $exception->getMessage());
        }

        try {
            $service->toggleActive($adminB, $adminA);
            $this->fail('Stale demoted admin must not be able to deactivate the last active admin.');
        } catch (StaffRoleException $exception) {
            $this->assertStringContainsString('مدیر کل', $exception->getMessage());
        }

        $adminA->refresh();
        $this->assertTrue($adminA->hasRole('admin'));
        $this->assertTrue((bool) $adminA->is_active);

        $this->assertSame(1, StaffUser::query()
            ->where('is_active', true)
            ->whereHas('roles', static fn ($q) => $q->where('roles.name', 'admin'))
            ->count());

        // And the sole active admin is detected as "last active admin" under lock.
        $this->assertTrue(DB::transaction(function () use ($service, $adminA) {
            $service->lockAdminRole();
            $locked = $service->lockStaffUser($adminA->id);

            return $service->isLastActiveAdmin($locked);
        }));
    }

    public function test_update_roles_and_toggle_active_sync_and_audit_atomically(): void
    {
        $admin = $this->makeStaff('admin', ['name' => 'مدیر کل اصلی']);
        $receptionist = $this->makeStaff('receptionist', ['name' => 'اپراتور پذیرش']);

        $this->actingAs($admin, 'staff');

        // toggle-active off
        $this->from('/admin/staff')
            ->patch('/admin/staff/' . $receptionist->id . '/toggle-active')
            ->assertRedirect('/admin/staff')
            ->assertSessionHas('success');
        $this->assertFalse((bool) $receptionist->fresh()->is_active);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'staff.active_toggled',
            'auditable_type' => StaffUser::class,
            'auditable_id' => $receptionist->id,
        ]);
        $toggleLog = AuditLog::query()->where('action', 'staff.active_toggled')->latest('id')->firstOrFail();
        $this->assertSame(['is_active' => true], $toggleLog->old_values);
        $this->assertSame(['staff_user_id' => $receptionist->id, 'is_active' => false], $toggleLog->new_values);

        // toggle-active back on
        $this->from('/admin/staff')
            ->patch('/admin/staff/' . $receptionist->id . '/toggle-active')
            ->assertRedirect('/admin/staff')
            ->assertSessionHas('success');
        $this->assertTrue((bool) $receptionist->fresh()->is_active);

        // role sync: receptionist -> doctor + technician
        $this->from('/admin/staff')
            ->patch('/admin/staff/' . $receptionist->id . '/roles', ['roles' => ['doctor', 'technician']])
            ->assertRedirect('/admin/staff')
            ->assertSessionHas('success');

        $fresh = $receptionist->fresh();
        $this->assertTrue($fresh->hasRole('doctor'));
        $this->assertTrue($fresh->hasRole('technician'));
        $this->assertFalse($fresh->hasRole('receptionist'));

        $roleLog = AuditLog::query()->where('action', 'staff.roles_updated')->latest('id')->firstOrFail();
        $this->assertSame(['roles' => ['receptionist']], $roleLog->old_values);
        $this->assertSame(['staff_user_id' => $receptionist->id, 'roles' => ['doctor', 'technician']], $roleLog->new_values);

        // Invalid role name through the service: throws BEFORE any mutation or audit row.
        $rolesBefore = $receptionist->fresh()->roles()->pluck('roles.name')->sort()->values()->all();
        $auditBefore = AuditLog::query()->where('action', 'staff.roles_updated')->count();

        try {
            app(StaffRoleManagementService::class)->updateRoles($admin, $receptionist->fresh(), ['super_wizard']);
            $this->fail('Invalid role name must be rejected.');
        } catch (StaffRoleException $exception) {
            $this->assertStringContainsString('نقش', $exception->getMessage());
        }

        $this->assertSame($rolesBefore, $receptionist->fresh()->roles()->pluck('roles.name')->sort()->values()->all());
        $this->assertSame($auditBefore, AuditLog::query()->where('action', 'staff.roles_updated')->count());
    }

    public function test_update_staff_rolls_back_profile_change_when_a_write_fails_inside_the_transaction(): void
    {
        $admin = $this->makeStaff('admin', ['name' => 'مدیر کل اصلی']);
        $target = $this->makeStaff('receptionist', ['name' => 'نام قبلی', 'phone' => '09121110001']);
        $other = $this->makeStaff('doctor', ['name' => 'پزشک دیگر', 'phone' => '09121110002']);

        $auditBefore = AuditLog::query()->where('action', 'staff.updated')->count();

        try {
            app(StaffRoleManagementService::class)->updateStaff(
                $admin,
                $target,
                [
                    'name' => 'نام تغییر یافته',
                    'phone' => $other->phone, // unique violation on staff_users.phone
                    'email' => null,
                    'is_active' => true,
                ],
                null,
                null,
            );
            $this->fail('Expected the unique phone violation to abort the transaction.');
        } catch (QueryException) {
            // expected
        }

        // Transaction rolled back: no partial profile update and no audit row.
        $this->assertSame('نام قبلی', $target->fresh()->name);
        $this->assertSame('09121110001', $target->fresh()->phone);
        $this->assertSame($auditBefore, AuditLog::query()->where('action', 'staff.updated')->count());
    }

    public function test_non_super_admin_cannot_touch_admin_accounts_and_admin_matrix_is_locked(): void
    {
        $managerRole = Role::query()->where('name', 'clinic_manager')->firstOrFail();
        $rolesManage = Permission::query()->where('name', 'roles.manage')->firstOrFail();
        $managerRole->permissions()->syncWithoutDetaching([$rolesManage->id]);

        $manager = $this->makeStaff('clinic_manager', ['name' => 'مدیر اجرایی']);
        $admin = $this->makeStaff('admin', ['name' => 'مدیر کل اصلی']);
        $receptionist = $this->makeStaff('receptionist', ['name' => 'اپراتور']);
        $adminRole = Role::query()->where('name', 'admin')->firstOrFail();

        $this->actingAs($manager, 'staff');

        // Roles / admins matrix page is Super Admin only.
        $this->get('/admin/roles')->assertForbidden();

        // Cannot deactivate / edit / change roles of an admin account.
        $this->from('/admin/staff')
            ->patch('/admin/staff/' . $admin->id . '/toggle-active')
            ->assertRedirect('/admin/staff')
            ->assertSessionHas('error');
        $this->assertTrue((bool) $admin->fresh()->is_active);

        $this->from('/admin/staff')
            ->patch('/admin/staff/' . $admin->id, [
                'name' => 'تغییر غیرمجاز',
                'phone' => $admin->phone,
                'email' => $admin->email,
                'is_active' => '0',
                'roles' => ['admin'],
            ])
            ->assertRedirect('/admin/staff')
            ->assertSessionHas('error');
        $this->assertSame('مدیر کل اصلی', $admin->fresh()->name);

        $this->from('/admin/staff')
            ->patch('/admin/staff/' . $admin->id . '/roles', ['roles' => ['receptionist']])
            ->assertRedirect('/admin/staff')
            ->assertSessionHas('error');
        $this->assertTrue($admin->fresh()->hasRole('admin'));

        $this->get('/admin/staff/' . $admin->id . '/edit')->assertForbidden();

        // Cannot grant the admin role to a normal staff account.
        $this->from('/admin/staff')
            ->patch('/admin/staff/' . $receptionist->id . '/roles', ['roles' => ['admin']])
            ->assertRedirect('/admin/staff')
            ->assertSessionHas('error');
        $this->assertFalse($receptionist->fresh()->hasRole('admin'));

        // Cannot grant admin via the staff update form either.
        $this->from('/admin/staff')
            ->patch('/admin/staff/' . $receptionist->id, [
                'name' => $receptionist->name,
                'phone' => $receptionist->phone,
                'email' => $receptionist->email,
                'is_active' => '1',
                'roles' => ['admin'],
            ])
            ->assertRedirect('/admin/staff')
            ->assertSessionHas('error');
        $this->assertFalse($receptionist->fresh()->hasRole('admin'));

        // Cannot create a new staff account with the admin role.
        $this->from('/admin/staff/create')
            ->post('/admin/staff', [
                'name' => 'حساب مخفی',
                'phone' => '09121119999',
                'email' => 'hidden@example.com',
                'password' => 'StrongPass123!',
                'password_confirmation' => 'StrongPass123!',
                'is_active' => '1',
                'roles' => ['admin'],
            ])
            ->assertRedirect('/admin/staff/create')
            ->assertSessionHas('error');
        $this->assertNull(StaffUser::query()->where('phone', '09121119999')->first());

        // Admin matrix stays locked (route-level 403 for non-admin as well).
        $this->patch('/admin/roles/' . $adminRole->id . '/permissions', [
            'permissions' => [$rolesManage->id],
        ])->assertForbidden();

        // But the manager MAY still change a non-admin staff member's roles.
        $this->from('/admin/staff')
            ->patch('/admin/staff/' . $receptionist->id . '/roles', ['roles' => ['receptionist', 'technician']])
            ->assertRedirect('/admin/staff')
            ->assertSessionHas('success');
        $this->assertTrue($receptionist->fresh()->hasRole('technician'));
    }

    public function test_super_admin_role_permission_matrix_update_still_works_and_admin_matrix_is_locked(): void
    {
        $superAdmin = $this->makeStaff('admin', ['name' => 'مدیر کل اصلی']);
        $receptionistRole = Role::query()->where('name', 'receptionist')->firstOrFail();
        $adminRole = Role::query()->where('name', 'admin')->firstOrFail();
        $permission = Permission::query()->where('name', 'patients.view')->firstOrFail();

        $this->actingAs($superAdmin, 'staff');

        $this->patch('/admin/roles/' . $receptionistRole->id . '/permissions', [
            'permissions' => [$permission->id],
        ])->assertRedirect(route('admin.roles.index'))->assertSessionHas('success');

        $this->assertSame(
            [$permission->id],
            $receptionistRole->permissions()->pluck('permissions.id')->map(static fn ($id) => (int) $id)->all()
        );

        $log = AuditLog::query()->where('action', 'roles.permissions_updated')->latest('id')->firstOrFail();
        $this->assertSame($receptionistRole->id, $log->auditable_id);
        $this->assertSame($permission->name, $log->new_values['permissions'][0]);

        // admin matrix is locked
        $this->patch('/admin/roles/' . $adminRole->id . '/permissions', [
            'permissions' => [$permission->id],
        ])->assertRedirect(route('admin.roles.index'))->assertSessionHas('error');
        $this->assertNotSame(
            [$permission->id],
            $adminRole->permissions()->pluck('permissions.id')->map(static fn ($id) => (int) $id)->all()
        );
    }

    // ---------------------------------------------------------------------
    // P-01 — Atomic primary patient insurance
    // ---------------------------------------------------------------------

    public function test_patient_insurance_primary_switch_keeps_exactly_one_primary(): void
    {
        $patient = $this->makePatient();

        $companyA = InsuranceCompany::query()->create([
            'name' => 'بیمه الف',
            'code' => 'INS-A',
            'is_active' => true,
        ]);
        $companyB = InsuranceCompany::query()->create([
            'name' => 'بیمه ب',
            'code' => 'INS-B',
            'is_active' => true,
        ]);
        $companyC = InsuranceCompany::query()->create([
            'name' => 'بیمه ج',
            'code' => 'INS-C',
            'is_active' => true,
        ]);

        $this->actingAs($patient, 'patient');

        // 1) First insurance becomes primary automatically.
        $this->post('/panel/profile/insurances', [
            'insurance_company_id' => $companyA->id,
            'policy_number' => 'POL-001',
        ])->assertRedirect(route('patient.profile.index') . '#insurances');

        // 2) Adding a second one with is_primary=1 clears the previous primary.
        $this->post('/panel/profile/insurances', [
            'insurance_company_id' => $companyB->id,
            'policy_number' => 'POL-002',
            'is_primary' => '1',
        ])->assertRedirect(route('patient.profile.index') . '#insurances');

        $insurances = PatientInsurance::query()->where('patient_id', $patient->id)->orderBy('id')->get();
        $this->assertCount(2, $insurances);
        $this->assertSame(1, PatientInsurance::query()->where('patient_id', $patient->id)->where('is_primary', true)->count());
        $this->assertFalse((bool) $insurances[0]->is_primary);
        $this->assertTrue((bool) $insurances[1]->is_primary);

        // 3) Adding a third WITHOUT is_primary keeps the existing primary.
        $this->post('/panel/profile/insurances', [
            'insurance_company_id' => $companyC->id,
            'policy_number' => 'POL-003',
        ])->assertRedirect(route('patient.profile.index') . '#insurances');

        $this->assertSame(1, PatientInsurance::query()->where('patient_id', $patient->id)->where('is_primary', true)->count());
        $this->assertTrue((bool) PatientInsurance::query()->where('policy_number', 'POL-002')->firstOrFail()->is_primary);

        // 4) Deleting the primary promotes exactly one remaining insurance.
        $primaryId = (int) PatientInsurance::query()->where('policy_number', 'POL-002')->value('id');

        $this->delete('/panel/profile/insurances/' . $primaryId)
            ->assertRedirect(route('patient.profile.index') . '#insurances');

        $this->assertSame(1, PatientInsurance::query()->where('patient_id', $patient->id)->where('is_primary', true)->count());
        $this->assertSame(2, PatientInsurance::query()->where('patient_id', $patient->id)->count());

        // Every added insurance has its audit row inside the same transaction.
        $this->assertSame(3, AuditLog::query()->where('action', 'patient.insurance_added')->where('patient_id', $patient->id)->count());
        $this->assertSame(1, AuditLog::query()->where('action', 'patient.insurance_removed')->where('patient_id', $patient->id)->count());
    }

    // ---------------------------------------------------------------------
    // I-04 / F-02 / F-03 — CSV injection, filenames, accurate export audit
    // ---------------------------------------------------------------------

    public function test_csv_sanitizer_neutralizes_formula_variants_and_sanitizes_filenames(): void
    {
        $dangerous = [
            '=1+1',
            '=cmd|\' /C calc\'!A0',
            '  =cmd|\' /C calc\'!A0',
            "   \t =HYPERLINK(\"http://evil\")",
            "\t=1+1",
            "\r=1+1",
            "\n=1+1",
            " +1+1",
            ' @SUM(A1:A2)',
            '-2+3',
            "\u{00A0}=1+1",        // non-breaking space padding
            "\u{200B}=1+1",        // zero-width space padding
            "\xEF\xBB\xBF=1+1",    // BOM padding
        ];

        foreach ($dangerous as $payload) {
            $result = CsvSanitizer::sanitizeCell($payload);

            $this->assertStringStartsWith("'", $result, 'Formula payload must be prefixed with a single quote: ' . json_encode($payload));
        }

        $this->assertSame("'  =cmd|' /C calc'!A0", CsvSanitizer::sanitizeCell("  =cmd|' /C calc'!A0"));

        // Safe values are untouched.
        $this->assertSame('', CsvSanitizer::sanitizeCell(null));
        $this->assertSame('', CsvSanitizer::sanitizeCell(''));
        $this->assertSame('سلام دنیا', CsvSanitizer::sanitizeCell('سلام دنیا'));
        $this->assertSame('receptionist', CsvSanitizer::sanitizeCell('receptionist'));
        $this->assertSame('12345', CsvSanitizer::sanitizeCell('12345'));
        $this->assertSame('a=b', CsvSanitizer::sanitizeCell('a=b'));
        $this->assertSame('بله', CsvSanitizer::sanitizeCell(true));
        $this->assertSame('خیر', CsvSanitizer::sanitizeCell(false));

        // Filenames: no CR/LF, quotes, slashes, traversal or control characters.
        $this->assertSame('taban-appointments-20270101-101010.csv', CsvSanitizer::sanitizeFilename('taban-appointments-20270101-101010.csv'));

        // Traversal is stripped down to the last path segment only.
        $this->assertSame('passwd', CsvSanitizer::sanitizeFilename('../../etc/passwd'));
        $this->assertSame('passwd.csv', CsvSanitizer::sanitizeFilename('..\\..\\evil\\passwd.csv'));

        $unsafe = CsvSanitizer::sanitizeFilename("../../etc/boot.ini\r\nX-Injected: 1\"';.csv");
        $this->assertNotSame('', $unsafe);
        $this->assertDoesNotMatchRegularExpression('/[\r\n\x00-\x1F\x7F"\'\/\\\\:]/', $unsafe);
        $this->assertStringNotContainsString('..', $unsafe);
        $this->assertStringContainsString('boot.ini', $unsafe);

        $this->assertSame('export.csv', CsvSanitizer::sanitizeFilename(''));
        $this->assertSame('export.csv', CsvSanitizer::sanitizeFilename('...'));
        $this->assertSame('export.csv', CsvSanitizer::sanitizeFilename("///\\\r\n"));

        $long = CsvSanitizer::sanitizeFilename(str_repeat('a', 300) . '.csv');
        $this->assertLessThanOrEqual(120, strlen($long));
        $this->assertStringEndsWith('.csv', $long);
    }

    public function test_appointments_export_neutralizes_leading_space_formula_sanitizes_filename_and_records_accurate_audit(): void
    {
        [$branch, $service] = $this->makeBranchAndService();
        $admin = $this->makeStaff('admin', ['name' => 'مدیر کل اصلی']);
        $patient = $this->makePatient();

        $appointment = Appointment::query()->create([
            'booking_code' => 'TST-EXPORT-1',
            'patient_id' => $patient->id,
            'service_id' => $service->id,
            'clinic_branch_id' => $branch->id,
            'starts_at' => now()->addDays(2),
            'ends_at' => now()->addDays(2)->addMinutes(30),
            'status' => AppointmentStatus::CONFIRMED,
            'booking_source' => 'website',
            'confirmed_at' => now(),
            'referring_doctor_name' => "  =cmd|' /C calc'!A0",
            'priority' => 'normal',
            'service_price_snapshot' => 1000000,
            'final_price_snapshot' => 1000000,
            'insurance_share_amount' => 0,
            'discount_amount' => 0,
        ]);

        $response = $this->actingAs($admin, 'staff')->get('/admin/exports/appointments');

        $response->assertOk();

        // F-02: Content-Disposition filename is a clean ASCII export name.
        $disposition = (string) $response->baseResponse->headers->get('Content-Disposition');
        $this->assertStringContainsString('attachment', $disposition);
        $this->assertStringContainsString('taban-appointments-', $disposition);
        $this->assertStringEndsWith('.csv', str_replace('"', '', $disposition));
        $this->assertDoesNotMatchRegularExpression('/[\r\n]/', $disposition);

        // F-03: export.initiated is written BEFORE the stream with the matching row count.
        $initiated = AuditLog::query()->where('action', 'export.initiated')->latest('id')->first();
        $this->assertNotNull($initiated);
        $this->assertSame($admin->id, $initiated->staff_user_id);
        $this->assertSame('appointments', $initiated->new_values['resource']);
        $this->assertSame('csv', $initiated->new_values['format']);
        $this->assertSame(1, $initiated->new_values['rows']);
        $this->assertNull(AuditLog::query()->where('action', 'export.downloaded')->first());

        // Stream the CSV body (this runs the completion callback).
        $content = $response->streamedContent();
        $this->assertNotSame('', $content);
        $this->assertStringStartsWith("\xEF\xBB\xBF", $content);

        $rows = $this->parseCsv($content);
        $this->assertCount(2, $rows);

        $doctorColumn = array_search('پزشک ارجاع‌کننده', $rows[0], true);
        $this->assertNotFalse($doctorColumn);
        $this->assertSame("'  =cmd|' /C calc'!A0", $rows[1][$doctorColumn]);
        $this->assertSame('TST-EXPORT-1', $rows[1][0]);

        // F-03: export.downloaded is written AFTER streaming with the ACTUAL row count.
        $downloaded = AuditLog::query()->where('action', 'export.downloaded')->latest('id')->first();
        $this->assertNotNull($downloaded);
        $this->assertSame($admin->id, $downloaded->staff_user_id);
        $this->assertSame('appointments', $downloaded->new_values['resource']);
        $this->assertSame(1, $downloaded->new_values['rows']);
        $this->assertSame(1, $downloaded->new_values['rows_expected']);
        $this->assertTrue((bool) $downloaded->new_values['completed']);
    }

    public function test_audit_logs_export_snapshot_excludes_its_own_audit_rows_and_reports_actual_rows(): void
    {
        $admin = $this->makeStaff('admin', ['name' => 'مدیر کل اصلی']);

        foreach (['staff.login', 'staff.logout'] as $action) {
            AuditLog::query()->create([
                'staff_user_id' => $admin->id,
                'patient_id' => null,
                'action' => $action,
                'auditable_type' => StaffUser::class,
                'auditable_id' => $admin->id,
                'ip_address' => '127.0.0.1',
                'user_agent' => 'phpunit',
                'old_values' => null,
                'new_values' => null,
            ]);
        }

        $response = $this->actingAs($admin, 'staff')->get('/admin/exports/audit-logs');
        $response->assertOk();

        $initiated = AuditLog::query()->where('action', 'export.initiated')->latest('id')->firstOrFail();
        $this->assertSame('audit_logs', $initiated->new_values['resource']);
        $this->assertSame(2, $initiated->new_values['rows']);

        $rows = $this->parseCsv($response->streamedContent());

        // header + the 2 pre-existing rows only — never the export's own audit rows.
        $this->assertCount(3, $rows);

        $downloaded = AuditLog::query()->where('action', 'export.downloaded')->latest('id')->firstOrFail();
        $this->assertSame('audit_logs', $downloaded->new_values['resource']);
        $this->assertSame(2, $downloaded->new_values['rows']);
        $this->assertSame(2, $downloaded->new_values['rows_expected']);
        $this->assertTrue((bool) $downloaded->new_values['completed']);
    }

    // ---------------------------------------------------------------------
    // .env.example SMS block + Persian audit labels
    // ---------------------------------------------------------------------

    public function test_env_example_documents_all_sms_keys(): void
    {
        $example = (string) file_get_contents(base_path('.env.example'));

        foreach ([
            'SMS_DRIVER=log',
            'SMS_FROM=',
            'KAVENEGAR_API_KEY=',
            'MELIPAYAMAK_USERNAME=',
            'MELIPAYAMAK_PASSWORD=',
            'GHASEDAK_API_KEY=',
        ] as $line) {
            $this->assertStringContainsString($line, $example, '.env.example must document ' . $line);
        }

        $this->assertStringContainsString('config/services.php', $example);
    }

    public function test_audit_log_controller_has_persian_labels_for_new_v2_actions(): void
    {
        $controller = new AuditLogController();
        $method = new ReflectionMethod(AuditLogController::class, 'actionLabel');
        $method->setAccessible(true);

        $actions = [
            'payment.reconciled_paid',
            'payment.reconciled_failed',
            'payment.reconciled_unknown',
            'refund.status_updated',
            'medical_record.images_ready',
            'medical_record.report_ready',
            'staff.active_toggled',
            'staff.toggled_active',
            'staff.roles_updated',
            'staff.session_terminated_inactive',
            'export.initiated',
            'export.downloaded',
            'export.appointments',
            'export.insurances',
        ];

        foreach ($actions as $action) {
            $label = (string) $method->invoke($controller, $action);
            $this->assertNotSame($action, $label, 'Missing Persian label for action ' . $action);
            $this->assertMatchesRegularExpression('/[\x{0600}-\x{06FF}]/u', $label, 'Label must be Persian for ' . $action);
        }

        // Existing labels were not overwritten.
        $this->assertSame('ثبت درخواست استرداد', $method->invoke($controller, 'refund.created'));
        $this->assertSame('ورود پرسنل', $method->invoke($controller, 'staff.login'));

        // The audit page renders the Persian label for a new export.initiated row.
        $admin = $this->makeStaff('admin', ['name' => 'مدیر کل اصلی']);

        AuditLog::query()->create([
            'staff_user_id' => $admin->id,
            'patient_id' => null,
            'action' => 'export.initiated',
            'auditable_type' => null,
            'auditable_id' => null,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'phpunit',
            'old_values' => null,
            'new_values' => ['resource' => 'appointments', 'format' => 'csv', 'rows' => 3],
        ]);

        $this->actingAs($admin, 'staff')
            ->get('/admin/audit-logs')
            ->assertOk()
            ->assertSee('شروع تهیهٔ خروجی اکسل');
    }
}
