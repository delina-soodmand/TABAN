<?php

namespace Tests\Feature;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\AuditLog;
use App\Models\ClinicBranch;
use App\Models\ClinicSetting;
use App\Models\InsuranceCompany;
use App\Models\MedicalRecord;
use App\Models\MedicalRecordFile;
use App\Models\OtpCode;
use App\Models\Patient;
use App\Models\PatientInsurance;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\StaffUser;
use App\Services\Sms\SmsService;
use App\Support\ClinicSettings;
use App\Support\PatientSession;
use Carbon\Carbon;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class TabanSecurityAndRulesTest extends TestCase
{
    use RefreshDatabase;

    private int $phoneSeq = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([RoleSeeder::class, PermissionSeeder::class, RolePermissionSeeder::class]);
        ClinicSettings::flush();
    }

    protected function tearDown(): void
    {
        ClinicSettings::flush();
        parent::tearDown();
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

    private function setClinicSetting(string $key, string $value): void
    {
        ClinicSetting::query()->updateOrCreate(
            ['key' => $key],
            ['value' => $value, 'type' => 'string', 'is_public' => true],
        );

        ClinicSettings::flush();
    }

    private function makeBranchAndService(array $serviceOverrides = []): array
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

        $service = Service::query()->create(array_merge([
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
        ], $serviceOverrides));

        return [$branch, $service];
    }

    // ---------------------------------------------------------------------
    // 1) Admin login brute-force protection
    // ---------------------------------------------------------------------

    public function test_admin_login_rate_limiting_blocks_after_five_failures_with_persian_error_and_audit_without_password(): void
    {
        $staff = $this->makeStaff('admin', ['email' => 'Admin@Example.com', 'password' => 'CorrectPass123!']);

        for ($i = 0; $i < 5; $i++) {
            $response = $this->from('/admin/login')->post('/admin/login', [
                'login' => 'Admin@Example.com',
                'password' => 'wrong-password-' . $i,
            ]);

            $response->assertRedirect('/admin/login');
            $response->assertSessionHasErrors('login');
            $this->assertGuest('staff');
        }

        $blocked = $this->from('/admin/login')->post('/admin/login', [
            'login' => 'Admin@Example.com',
            'password' => 'wrong-password-final',
        ]);

        $blocked->assertRedirect('/admin/login');
        $blocked->assertSessionHasErrors('login');

        $message = (string) session('errors')->first('login');
        $this->assertStringContainsString('تلاش‌های ناموفق', $message);
        $this->assertStringContainsString('ثانیه', $message);
        $this->assertGuest('staff');

        $log = AuditLog::query()->where('action', 'auth.admin_login_throttled')->latest('id')->first();
        $this->assertNotNull($log, 'Expected auth.admin_login_throttled audit row.');

        $encoded = json_encode($log->new_values, JSON_UNESCAPED_UNICODE);
        $this->assertStringNotContainsString('wrong-password', (string) $encoded);
        $this->assertStringNotContainsString('CorrectPass123!', (string) $encoded);
        $this->assertStringNotContainsString('Admin@Example.com', (string) $encoded);
        $this->assertSame('a***@example.com', $log->new_values['identifier_masked'] ?? null);
    }

    public function test_successful_admin_login_clears_the_failed_attempt_limiter(): void
    {
        $staff = $this->makeStaff('admin', ['email' => 'boss@example.com', 'password' => 'CorrectPass123!']);

        for ($i = 0; $i < 4; $i++) {
            $this->from('/admin/login')->post('/admin/login', [
                'login' => 'boss@example.com',
                'password' => 'wrong-password',
            ])->assertSessionHasErrors('login');
        }

        $key = 'boss@example.com|127.0.0.1';
        $this->assertGreaterThan(0, RateLimiter::attempts($key));

        $response = $this->post('/admin/login', [
            'login' => 'boss@example.com',
            'password' => 'CorrectPass123!',
        ]);

        $response->assertRedirect(route('admin.dashboard'));
        $this->assertAuthenticatedAs($staff, 'staff');
        $this->assertSame(0, RateLimiter::attempts($key));
    }

    public function test_inactive_staff_cannot_login_and_is_logged_out(): void
    {
        $inactive = $this->makeStaff('receptionist', [
            'email' => 'inactive@example.com',
            'password' => 'CorrectPass123!',
            'is_active' => false,
        ]);

        $response = $this->from('/admin/login')->post('/admin/login', [
            'login' => 'inactive@example.com',
            'password' => 'CorrectPass123!',
        ]);

        $response->assertRedirect('/admin/login');
        $response->assertSessionHasErrors('login');
        $this->assertStringContainsString('غیرفعال', (string) session('errors')->first('login'));
        $this->assertGuest('staff');

        // An inactive account with an existing session is rejected + logged out by middleware.
        $this->actingAs($inactive, 'staff');

        $this->get('/admin/dashboard')->assertRedirect(route('admin.login'));
        $this->assertGuest('staff');
    }

    // ---------------------------------------------------------------------
    // 2) Super Admin roles matrix
    // ---------------------------------------------------------------------

    public function test_non_admin_clinic_manager_with_roles_manage_gets_403_on_roles_and_cannot_touch_admin_accounts(): void
    {
        $managerRole = Role::query()->where('name', 'clinic_manager')->firstOrFail();
        $rolesManage = Permission::query()->where('name', 'roles.manage')->firstOrFail();
        $managerRole->permissions()->syncWithoutDetaching([$rolesManage->id]);

        $manager = $this->makeStaff('clinic_manager', ['name' => 'مدیر اجرایی']);
        $admin = $this->makeStaff('admin', ['name' => 'مدیر کل اصلی']);

        $this->assertTrue($manager->hasPermission('roles.manage'));
        $this->assertTrue($manager->hasPermission('staff.manage'));

        $this->actingAs($manager, 'staff');

        $this->get('/admin/roles')->assertForbidden();

        $this->from('/admin/staff')->patch('/admin/staff/' . $admin->id . '/toggle-active')
            ->assertRedirect('/admin/staff')
            ->assertSessionHas('error');

        $this->assertTrue((bool) $admin->fresh()->is_active);

        $this->from('/admin/staff')->patch('/admin/staff/' . $admin->id, [
            'name' => 'تغییر غیرمجاز',
            'phone' => $admin->phone,
            'email' => $admin->email,
            'is_active' => '0',
        ])->assertRedirect('/admin/staff')->assertSessionHas('error');

        $admin->refresh();
        $this->assertSame('مدیر کل اصلی', $admin->name);
        $this->assertTrue((bool) $admin->is_active);

        $this->from('/admin/staff')->patch('/admin/staff/' . $admin->id . '/roles', [
            'roles' => ['receptionist'],
        ])->assertRedirect('/admin/staff')->assertSessionHas('error');

        $this->assertTrue($admin->fresh()->hasRole('admin'));

        $this->get('/admin/staff/' . $admin->id . '/edit')->assertForbidden();
    }

    public function test_super_admin_can_create_promote_demote_and_update_permissions_but_cannot_demote_self(): void
    {
        $superAdmin = $this->makeStaff('admin', ['name' => 'مدیر کل اصلی']);
        $operator = $this->makeStaff('receptionist', ['name' => 'اپراتور پذیرش']);

        $this->actingAs($superAdmin, 'staff');

        // Create a new admin
        $create = $this->post('/admin/roles/admins', [
            'name' => 'مدیر کل جدید',
            'phone' => '09121234567',
            'email' => 'newadmin@example.com',
            'password' => 'StrongPass123!',
            'password_confirmation' => 'StrongPass123!',
            'is_active' => '1',
        ]);

        $create->assertRedirect(route('admin.roles.index'));
        $create->assertSessionHas('success');

        $created = StaffUser::query()->where('phone', '09121234567')->firstOrFail();
        $this->assertTrue($created->hasRole('admin'));

        // Promote an existing active staff member (keeps their existing role)
        $promote = $this->post('/admin/roles/admins/promote', [
            'staff_user_id' => $operator->id,
        ]);

        $promote->assertRedirect(route('admin.roles.index'));
        $this->assertTrue($operator->fresh()->hasRole('admin'));
        $this->assertTrue($operator->fresh()->hasRole('receptionist'));

        // Demote another admin
        $demote = $this->delete('/admin/roles/admins/' . $operator->id);
        $demote->assertRedirect(route('admin.roles.index'));
        $this->assertFalse($operator->fresh()->hasRole('admin'));
        $this->assertTrue($operator->fresh()->hasRole('receptionist'));

        // Update role permissions matrix
        $receptionist = Role::query()->where('name', 'receptionist')->firstOrFail();
        $permission = Permission::query()->where('name', 'patients.view')->firstOrFail();

        $update = $this->patch('/admin/roles/' . $receptionist->id . '/permissions', [
            'permissions' => [$permission->id],
        ]);

        $update->assertRedirect(route('admin.roles.index'));
        $this->assertSame([$permission->id], $receptionist->permissions()->pluck('permissions.id')->map(fn ($id) => (int) $id)->all());

        // Admin role is locked (cannot be limited)
        $adminRole = Role::query()->where('name', 'admin')->firstOrFail();
        $this->patch('/admin/roles/' . $adminRole->id . '/permissions', [
            'permissions' => [$permission->id],
        ])->assertRedirect(route('admin.roles.index'))->assertSessionHas('error');

        // Cannot demote self (prevents self lock-out)
        $selfDemote = $this->from('/admin/roles')->delete('/admin/roles/admins/' . $superAdmin->id);
        $selfDemote->assertRedirect('/admin/roles');
        $selfDemote->assertSessionHas('error');
        $this->assertTrue($superAdmin->fresh()->hasRole('admin'));

        // Last active admin cannot deactivate/demote self via staff toggle either
        $this->from('/admin/staff')->patch('/admin/staff/' . $superAdmin->id . '/toggle-active')
            ->assertRedirect('/admin/staff')
            ->assertSessionHas('error');

        $this->assertTrue($superAdmin->fresh()->hasRole('admin'));
        $this->assertTrue((bool) $superAdmin->fresh()->is_active);
    }

    // ---------------------------------------------------------------------
    // 3) Private medical file disk + patient download rules
    // ---------------------------------------------------------------------

    public function test_admin_medical_record_download_rejects_non_private_disk_even_if_file_exists(): void
    {
        Storage::fake('private');
        Storage::fake('public');

        $admin = $this->makeStaff('admin');
        $patient = $this->makePatient();

        $record = MedicalRecord::query()->create([
            'patient_id' => $patient->id,
            'created_by_staff_user_id' => $admin->id,
            'record_type' => 'report',
            'title' => 'گزارش تست',
            'recorded_at' => now(),
            'is_visible_to_patient' => true,
            'published_at' => now(),
        ]);

        Storage::disk('public')->put('medical-records/leak.pdf', 'public-data');

        $publicFile = MedicalRecordFile::query()->create([
            'medical_record_id' => $record->id,
            'disk' => 'public',
            'file_path' => 'medical-records/leak.pdf',
            'original_name' => 'leak.pdf',
            'mime_type' => 'application/pdf',
            'file_category' => 'report',
            'publication_status' => 'published',
        ]);

        Storage::disk('private')->put('medical-records/ok.pdf', 'private-data');

        $privateFile = MedicalRecordFile::query()->create([
            'medical_record_id' => $record->id,
            'disk' => 'private',
            'file_path' => 'medical-records/ok.pdf',
            'original_name' => 'ok.pdf',
            'mime_type' => 'application/pdf',
            'file_category' => 'report',
            'publication_status' => 'published',
        ]);

        $this->actingAs($admin, 'staff');

        $this->get('/admin/medical-records/files/' . $publicFile->id . '/download')->assertNotFound();
        $this->get('/admin/medical-records/files/' . $privateFile->id . '/download')->assertOk();
    }

    public function test_patient_medical_record_download_blocks_non_private_disk_cross_patient_and_expired_window(): void
    {
        Storage::fake('private');
        Storage::fake('public');

        $patient = $this->makePatient();
        $otherPatient = $this->makePatient();

        $record = MedicalRecord::query()->create([
            'patient_id' => $patient->id,
            'record_type' => 'report',
            'title' => 'گزارش تصویربرداری',
            'recorded_at' => now(),
            'is_visible_to_patient' => true,
            'published_at' => now(),
            'download_expires_at' => now()->addDays(7),
        ]);

        Storage::disk('public')->put('medical-records/public.pdf', 'public-data');
        Storage::disk('private')->put('medical-records/private.pdf', 'private-data');

        $publicFile = MedicalRecordFile::query()->create([
            'medical_record_id' => $record->id,
            'disk' => 'public',
            'file_path' => 'medical-records/public.pdf',
            'original_name' => 'public.pdf',
            'mime_type' => 'application/pdf',
            'file_category' => 'report',
            'publication_status' => 'published',
        ]);

        $privateFile = MedicalRecordFile::query()->create([
            'medical_record_id' => $record->id,
            'disk' => 'private',
            'file_path' => 'medical-records/private.pdf',
            'original_name' => 'private.pdf',
            'mime_type' => 'application/pdf',
            'file_category' => 'report',
            'publication_status' => 'published',
        ]);

        $signed = fn (int $recordId, int $fileId): string => URL::temporarySignedRoute(
            'patient.records.download',
            now()->addMinutes(15),
            ['record' => $recordId, 'file' => $fileId],
        );

        // Non-private disk is rejected 404 even with a valid signed URL.
        $this->actingAs($patient, 'patient');
        $this->get($signed($record->id, $publicFile->id))->assertNotFound();

        // Private file within the 7-day window works.
        $this->get($signed($record->id, $privateFile->id))->assertOk();

        // Another patient cannot download this record/file (404).
        Auth::guard('patient')->logout();
        $this->actingAs($otherPatient, 'patient');
        $this->get($signed($record->id, $privateFile->id))->assertNotFound();

        // Expired 7-day window is blocked with a clear Persian error.
        Auth::guard('patient')->logout();
        $this->actingAs($patient, 'patient');
        $record->update(['download_expires_at' => now()->subDay()]);

        $expiredResponse = $this->get($signed($record->id, $privateFile->id));
        $expiredResponse->assertRedirect(route('patient.records.index'));
        $expiredResponse->assertSessionHas('error');
        $this->assertStringContainsString('مهلت', (string) session('error'));

        $this->assertDatabaseHas('audit_logs', [
            'patient_id' => $patient->id,
            'action' => 'medical_record.download_blocked_expired',
        ]);
    }

    // ---------------------------------------------------------------------
    // 4) Real clinic rules
    // ---------------------------------------------------------------------

    public function test_deposit_only_hides_full_service_price_from_the_patient(): void
    {
        $this->setClinicSetting('show_service_prices_to_patients', '0');
        $this->setClinicSetting('payment_mode', 'deposit_only');

        [$branch, $service] = $this->makeBranchAndService([
            'price' => 12345000,       // 1,234,500 toman
            'deposit_amount' => 2345000, // 234,500 toman
        ]);

        $patient = $this->makePatient();

        $response = $this->actingAs($patient, 'patient')->get('/panel/appointments/create');

        $response->assertOk();
        $response->assertSee('۲۳۴٬۵۰۰');
        $response->assertDontSee('۱٬۲۳۴٬۵۰۰');
    }

    public function test_allow_patient_cancellation_zero_blocks_patient_cancel(): void
    {
        $this->setClinicSetting('allow_patient_cancellation', '0');

        [$branch, $service] = $this->makeBranchAndService();
        $patient = $this->makePatient();

        $appointment = Appointment::query()->create([
            'booking_code' => 'TST-' . random_int(100000, 999999),
            'patient_id' => $patient->id,
            'service_id' => $service->id,
            'clinic_branch_id' => $branch->id,
            'starts_at' => now()->addDays(2),
            'ends_at' => now()->addDays(2)->addMinutes(30),
            'status' => AppointmentStatus::CONFIRMED,
            'booking_source' => 'website',
            'confirmed_at' => now(),
        ]);

        $response = $this->actingAs($patient, 'patient')->delete('/panel/appointments/' . $appointment->id);

        $response->assertRedirect(route('patient.appointments.index'));
        $response->assertSessionHas('error');
        $this->assertStringContainsString('لغو نوبت', (string) session('error'));
        $this->assertSame(AppointmentStatus::CONFIRMED, $appointment->fresh()->status);
    }

    public function test_foreign_patient_profile_accepts_passport_number_without_national_code(): void
    {
        $patient = $this->makePatient(['national_code' => null, 'is_foreign' => false]);

        $response = $this->actingAs($patient, 'patient')->put('/panel/profile', [
            'first_name' => 'سارا',
            'last_name' => 'احمدی',
            'gender' => 'female',
            'is_foreign' => '1',
            'passport_number' => 'A1234567',
        ]);

        $response->assertRedirect(route('patient.profile.index'));
        $response->assertSessionHasNoErrors();

        $patient->refresh();
        $this->assertTrue((bool) $patient->is_foreign);
        $this->assertSame('A1234567', $patient->passport_number);
        $this->assertNull($patient->national_code);
    }

    public function test_insured_booking_requires_referral_code_or_file_while_uninsured_does_not(): void
    {
        [$branch, $service] = $this->makeBranchAndService([
            'price' => 1000000,
            'deposit_amount' => 0,
        ]);

        $patient = $this->makePatient();

        $company = InsuranceCompany::query()->create([
            'name' => 'بیمه تست',
            'code' => 'INS-' . random_int(10000, 99999),
            'is_active' => true,
        ]);

        $patientInsurance = PatientInsurance::query()->create([
            'patient_id' => $patient->id,
            'insurance_company_id' => $company->id,
            'is_primary' => true,
        ]);

        $slot1 = Carbon::now()->addDay()->setTime(10, 0)->format('Y-m-d H:i');
        $slot2 = Carbon::now()->addDays(2)->setTime(10, 0)->format('Y-m-d H:i');

        $basePayload = [
            'clinic_branch_id' => $branch->id,
            'service_id' => $service->id,
            'safety_pregnant' => 'no',
            'safety_metal' => 'no',
            'safety_contrast' => 'no',
            'terms' => '1',
        ];

        $this->actingAs($patient, 'patient');

        // Insured without referral code or file -> blocked, no appointment created.
        $failed = $this->post('/panel/appointments', array_merge($basePayload, [
            'selected_slot' => $slot1,
            'patient_insurance_id' => $patientInsurance->id,
        ]));

        $failed->assertSessionHasErrors(['referral_tracking_code', 'referral_file']);
        $this->assertDatabaseCount('appointments', 0);

        // Insured with referral tracking code -> succeeds.
        $insured = $this->post('/panel/appointments', array_merge($basePayload, [
            'selected_slot' => $slot1,
            'patient_insurance_id' => $patientInsurance->id,
            'referral_tracking_code' => 'REF-123456',
        ]));

        $insured->assertSessionHasNoErrors();
        $insured->assertRedirect(route('patient.appointments.index'));

        $insuredAppointment = Appointment::query()->firstOrFail();
        $this->assertSame($patientInsurance->id, $insuredAppointment->patient_insurance_id);
        $this->assertSame('REF-123456', $insuredAppointment->referral_tracking_code);

        // Uninsured booking -> succeeds without any referral.
        $uninsured = $this->post('/panel/appointments', array_merge($basePayload, [
            'selected_slot' => $slot2,
        ]));

        $uninsured->assertSessionHasNoErrors();
        $uninsured->assertRedirect(route('patient.appointments.index'));

        $uninsuredAppointment = Appointment::query()->where('id', '!=', $insuredAppointment->id)->firstOrFail();
        $this->assertNull($uninsuredAppointment->patient_insurance_id);
        $this->assertNull($uninsuredAppointment->referral_tracking_code);
    }

    // ---------------------------------------------------------------------
    // 5) Guard-scoped patient session currentness
    // ---------------------------------------------------------------------

    public function test_patient_session_mismatch_logs_out_only_patient_and_keeps_active_staff_session(): void
    {
        $patient = $this->makePatient();
        $staff = $this->makeStaff('admin');

        $auth = $this->app['auth'];
        $auth->guard('staff')->login($staff);
        $auth->guard('patient')->login($patient);

        session()->put(PatientSession::SESSION_KEY, 'stale-epoch');
        Cache::forever(PatientSession::epochKey($patient->id), 'fresh-epoch');

        $staffSessionKey = $auth->guard('staff')->getName();
        $patientSessionKey = $auth->guard('patient')->getName();

        $this->assertTrue(session()->has($staffSessionKey));
        $this->assertTrue(session()->has($patientSessionKey));

        // First request establishes the test client's session cookie without touching patient.session.
        $this->get('/admin/login')->assertRedirect(route('admin.dashboard'));

        $csrfTokenBefore = session()->token();

        $response = $this->get('/panel/dashboard');

        $response->assertRedirect(route('patient.auth.login'));
        $response->assertSessionHas('error');

        $this->assertFalse(session()->has($patientSessionKey));
        $this->assertNull(session(PatientSession::SESSION_KEY));

        // The active staff guard session in the SAME session must survive intact,
        // and the CSRF token is NOT rotated while a staff session shares it.
        $this->assertTrue(session()->has($staffSessionKey));
        $this->assertSame($csrfTokenBefore, session()->token());

        $auth->forgetGuards();
        $this->assertTrue($auth->guard('staff')->check(), 'Staff guard must stay authenticated after patient epoch logout.');
        $this->assertFalse($auth->guard('patient')->check());
    }

    // ---------------------------------------------------------------------
    // 6) SmsService honesty + OtpLoginController integration
    // ---------------------------------------------------------------------

    public function test_sms_service_local_log_driver_succeeds_and_writes_local_otp_log(): void
    {
        config(['services.sms.driver' => 'log']);
        Log::spy();

        $result = app(SmsService::class)->sendOtp('09121234567', '654321');

        $this->assertTrue($result['ok']);
        $this->assertSame('log', $result['driver']);
        $this->assertNull($result['provider_message_id']);
        $this->assertNull($result['error']);

        Log::shouldHaveReceived('info')->once()->withArgs(function (string $message, array $context): bool {
            return str_contains($message, 'LOCAL OTP')
                && ($context['code'] ?? null) === '654321'
                && ($context['phone'] ?? null) === '09121234567';
        });
    }

    public function test_sms_service_production_log_driver_returns_ok_false_honestly(): void
    {
        config(['services.sms.driver' => 'log']);

        $originalEnv = $this->app['env'];
        $this->app['env'] = 'production';

        try {
            $result = app(SmsService::class)->sendOtp('09121234567', '654321');
            $scenarioResult = app(SmsService::class)->sendScenario(
                'appointment_confirmed',
                '09121234567',
                'نوبت شما تأیید شد.',
                ['appointment_id' => 1],
            );
        } finally {
            $this->app['env'] = $originalEnv;
        }

        $this->assertFalse($result['ok']);
        $this->assertSame('log', $result['driver']);
        $this->assertSame(SmsService::ERROR_NOT_CONFIGURED, $result['error']);
        $this->assertNull($result['provider_message_id']);

        $this->assertFalse($scenarioResult['ok']);
        $this->assertSame(SmsService::ERROR_NOT_CONFIGURED, $scenarioResult['error']);
    }

    public function test_otp_dispatch_failure_rolls_back_otp_and_shows_clear_error(): void
    {
        $patient = $this->makePatient(['phone' => '09121234567']);

        $this->mock(SmsService::class, function ($mock): void {
            $mock->shouldReceive('sendOtp')->once()->andReturn([
                'ok' => false,
                'driver' => 'log',
                'provider_message_id' => null,
                'error' => SmsService::ERROR_NOT_CONFIGURED,
            ]);
        });

        $response = $this->post('/panel/login/otp', [
            'phone' => '09121234567',
        ]);

        $response->assertRedirect(route('patient.auth.login'));
        $response->assertSessionHas('error');

        $error = (string) session('error');
        $this->assertStringContainsString(SmsService::ERROR_NOT_CONFIGURED, $error);

        // Honest failure (A-01): the OTP row is committed first, then compensated with
        // consumed_at = now() when the SMS gateway fails. The failed code can never be
        // used and the 60s resend cooldown is NOT unfairly burned.
        $otp = OtpCode::query()->where('phone', '09121234567')->latest('id')->first();
        $this->assertNotNull($otp, 'OTP row must be committed before SMS dispatch.');
        $this->assertNotNull($otp->consumed_at, 'Failed SMS must compensate the OTP row by marking it consumed.');
        $this->assertSame(0, OtpCode::query()->where('phone', '09121234567')->whereNull('consumed_at')->count());
        $this->assertFalse(session()->has('patient_otp_phone'));
    }
}
