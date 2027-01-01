<?php

namespace Tests\Feature;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\AuditLog;
use App\Models\ClinicBranch;
use App\Models\ClinicSetting;
use App\Models\MedicalRecord;
use App\Models\MedicalRecordFile;
use App\Models\OtpCode;
use App\Models\Patient;
use App\Models\Payment;
use App\Models\Role;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\StaffUser;
use App\Services\Booking\AppointmentCancellationService;
use App\Services\Booking\BookingDomainException;
use App\Services\Booking\BookingLockHelper;
use App\Services\Sms\SmsService;
use App\Support\ClinicSettings;
use Carbon\Carbon;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

/**
 * TABAN v2 Hardening — Track 2 audit test.
 *
 * Covers:
 *   L-01 two-stage visibility (draft report hidden + 404 after markImagesReady)
 *   L-02 stage ordering (report-ready rejected before images-ready)
 *   L-03 honest notification (no fake SMS claim when no provider configured)
 *   A-01 OTP row committed before SMS; failed SMS compensated without burning cooldown
 *   A-02 atomic otp_send lock (busy request gets graceful warning)
 *   A-05 disambiguation failures do not burn the OTP brute-force budget
 *   A-06/M-03 taban:prune-expired-otps deletes old rows
 *   D-01 booking audit log written inside the booking transaction
 *   D-02 duplicate idempotency_key returns the same appointment
 *   D-05/D-06/D-07 locked models returned and fresh duration used for ends_at
 *   J-02 prescription file deletion deferred to DB::afterCommit
 */
class TabanRecordsOtpAndBookingAuditTest extends TestCase
{
    // Real commits (tables emptied between tests instead of wrapping the test in a
    // transaction) so DB::afterCommit and the OTP outbox transaction separation are
    // exercised for real. Uses RefreshDatabase only for its in-memory SQLite PDO
    // persistence helpers; refreshDatabase() below is overridden on purpose.
    use RefreshDatabase;

    private int $phoneSeq = 0;

    /**
     * Runs BEFORE setUp(): migrate once per PHPUnit process, persist the in-memory
     * SQLite PDO between tests, and empty every table instead of starting the
     * usual wrapping transaction (so commits / rollbacks / DB::afterCommit are real).
     */
    public function refreshDatabase(): void
    {
        if ($this->usingInMemoryDatabases()) {
            $this->restoreInMemoryDatabase();
        }

        if (! RefreshDatabaseState::$migrated) {
            $this->artisan('migrate:fresh');
            $this->app[\Illuminate\Contracts\Console\Kernel::class]->setArtisan(null);
            $this->updateLocalCacheOfInMemoryDatabases();
            RefreshDatabaseState::$migrated = true;

            return;
        }

        $this->truncateAllTables();
    }

    private function truncateAllTables(): void
    {
        $tables = collect(DB::select("select name from sqlite_master where type = 'table' and name not like 'sqlite_%'"))
            ->pluck('name')
            ->reject(static fn (string $name): bool => in_array($name, ['migrations', 'sqlite_sequence'], true))
            ->values();

        DB::statement('PRAGMA foreign_keys = OFF');

        try {
            foreach ($tables as $table) {
                DB::table($table)->delete();
            }
        } finally {
            DB::statement('PRAGMA foreign_keys = ON');
        }
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([RoleSeeder::class, PermissionSeeder::class, RolePermissionSeeder::class]);
        ClinicSettings::flush();
        config(['services.sms.driver' => 'log']);
    }

    protected function tearDown(): void
    {
        ClinicSettings::flush();
        \App\Models\AppointmentFormAnswer::flushEventListeners();
        Service::flushEventListeners();
        $this->truncateAllTables();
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
            'patient_code' => $overrides['patient_code'] ?? null,
            'is_foreign' => false,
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

    private function makeRecordPatientAdmin(): array
    {
        Storage::fake('private');

        $admin = $this->makeStaff('admin');
        $patient = $this->makePatient();

        $record = MedicalRecord::query()->create([
            'patient_id' => $patient->id,
            'created_by_staff_user_id' => $admin->id,
            'record_type' => 'imaging',
            'title' => 'MRI زانو راست',
            'recorded_at' => now(),
        ]);

        return [$admin, $patient, $record];
    }

    private function makeFile(MedicalRecord $record, string $name, string $category, string $path, string $mime): MedicalRecordFile
    {
        Storage::disk('private')->put($path, 'file-body-' . $name);

        return MedicalRecordFile::query()->create([
            'medical_record_id' => $record->id,
            'disk' => 'private',
            'file_path' => $path,
            'original_name' => $name,
            'mime_type' => $mime,
            'file_size' => 100,
            'file_category' => $category,
            'publication_status' => 'draft',
        ]);
    }

    /**
     * Valid booking payload for the patient online store() endpoint.
     */
    private function bookingPayload(ClinicBranch $branch, Service $service, string $slot): array
    {
        return [
            'clinic_branch_id' => $branch->id,
            'service_id' => $service->id,
            'selected_slot' => $slot,
            'safety_pregnant' => 'no',
            'safety_metal' => 'no',
            'safety_contrast' => 'no',
            'terms' => '1',
        ];
    }

    // ---------------------------------------------------------------------
    // L-01 + L-03: stage 1 publishes ONLY images; draft report stays hidden
    // ---------------------------------------------------------------------

    public function test_l01_mark_images_ready_publishes_only_images_and_draft_report_is_hidden_and_404_on_download(): void
    {
        [$admin, $patient, $record] = $this->makeRecordPatientAdmin();

        $image = $this->makeFile($record, 'scan-1.jpg', 'image', 'medical-records/2027/01/scan-1.jpg', 'image/jpeg');
        $report = $this->makeFile($record, 'final-report.pdf', 'report', 'medical-records/2027/01/final-report.pdf', 'application/pdf');

        // L-03: unconfigured provider (log driver is not a real clinic gateway):
        // the controller must not call sendScenario and must not claim an SMS was sent.
        $this->mock(SmsService::class, function ($mock): void {
            $mock->shouldReceive('isConfigured')->andReturn(false);
            $mock->shouldReceive('driver')->andReturn('log');
            $mock->shouldNotReceive('sendScenario');
        });

        $response = $this->actingAs($admin, 'staff')
            ->patch(route('admin.medical-records.images-ready', $record));

        $response->assertRedirect();
        $response->assertSessionHas('success');

        $flash = (string) session('success');
        $this->assertStringContainsString('پس از پیکربندی درگاه', $flash);
        $this->assertStringNotContainsString('پیامک اطلاع‌رسانی برای بیمار ارسال شد', $flash);

        // Only the image file was published.
        $image->refresh();
        $report->refresh();

        $this->assertSame('published', $image->publication_status);
        $this->assertNotNull($image->published_at);
        $this->assertSame($admin->id, $image->published_by_staff_user_id);

        $this->assertSame('draft', $report->publication_status);
        $this->assertNull($report->published_at);

        $record->refresh();
        $this->assertTrue((bool) $record->is_visible_to_patient);
        $this->assertNotNull($record->images_ready_at);
        $this->assertNull($record->report_ready_at);
        $this->assertNotNull($record->published_at);
        $this->assertNotNull($record->download_expires_at);

        // L-03: honest notification status recorded in the audit log.
        $audit = AuditLog::query()
            ->where('action', 'medical_record.images_ready')
            ->where('auditable_id', $record->id)
            ->latest('id')
            ->first();

        $this->assertNotNull($audit);
        $this->assertSame('pending_provider', $audit->new_values['notification_status'] ?? null);
        $this->assertSame(1, (int) ($audit->new_values['published_image_files'] ?? 0));

        // Admin show page renders the new category + publication status badge.
        $this->actingAs($admin, 'staff');
        $this->get(route('admin.medical-records.show', $record))
            ->assertOk()
            ->assertSee('scan-1.jpg')
            ->assertSee('منتشرشده')
            ->assertSee('پیش‌نویس (پنهان از بیمار)');

        // Patient portal: the draft report is NOT listed.
        $this->actingAs($patient, 'patient');

        $index = $this->get('/panel/records');
        $index->assertOk();
        $index->assertSee('scan-1.jpg');
        $index->assertDontSee('final-report.pdf');

        $signed = fn (int $recordId, int $fileId): string => URL::temporarySignedRoute(
            'patient.records.download',
            now()->addMinutes(15),
            ['record' => $recordId, 'file' => $fileId],
        );

        // L-01 CRITICAL: the draft report returns 404 even with a valid signed URL.
        $this->get($signed($record->id, $report->id))->assertNotFound();

        // The published image is downloadable inside the 7-day window.
        $this->get($signed($record->id, $image->id))->assertOk();
    }

    // ---------------------------------------------------------------------
    // L-02: stage 2 is rejected until stage 1 is recorded, then publishes reports
    // ---------------------------------------------------------------------

    public function test_l02_report_ready_is_rejected_before_images_ready_and_succeeds_after(): void
    {
        [$admin, $patient, $record] = $this->makeRecordPatientAdmin();

        $image = $this->makeFile($record, 'scan-2.jpg', 'image', 'medical-records/2027/01/scan-2.jpg', 'image/jpeg');
        $report = $this->makeFile($record, 'report-2.pdf', 'report', 'medical-records/2027/01/report-2.pdf', 'application/pdf');

        $this->mock(SmsService::class, function ($mock): void {
            $mock->shouldReceive('isConfigured')->andReturn(false);
            $mock->shouldReceive('driver')->andReturn('log');
            $mock->shouldNotReceive('sendScenario');
        });

        // Stage 2 before stage 1 -> validation error, nothing published.
        $early = $this->actingAs($admin, 'staff')
            ->from(route('admin.medical-records.show', $record))
            ->patch(route('admin.medical-records.report-ready', $record));

        $early->assertRedirect(route('admin.medical-records.show', $record));
        $early->assertSessionHasErrors('report_ready');

        $this->assertStringContainsString('ابتدا مرحلهٔ آماده شدن تصاویر', (string) session('errors')->first('report_ready'));

        $report->refresh();
        $record->refresh();
        $this->assertSame('draft', $report->publication_status);
        $this->assertNull($record->report_ready_at);
        $this->assertFalse((bool) $record->is_visible_to_patient);

        // Stage 1 -> image published, report still draft.
        $this->actingAs($admin, 'staff')
            ->patch(route('admin.medical-records.images-ready', $record))
            ->assertRedirect();

        $report->refresh();
        $this->assertSame('draft', $report->publication_status);

        // Stage 2 now succeeds and publishes the report.
        $ok = $this->actingAs($admin, 'staff')
            ->patch(route('admin.medical-records.report-ready', $record));

        $ok->assertRedirect();
        $ok->assertSessionHasNoErrors();
        $ok->assertSessionHas('success');
        $this->assertStringContainsString('پس از پیکربندی درگاه', (string) session('success'));

        $report->refresh();
        $record->refresh();

        $this->assertSame('published', $report->publication_status);
        $this->assertNotNull($report->published_at);
        $this->assertSame($admin->id, $report->published_by_staff_user_id);
        $this->assertNotNull($record->report_ready_at);
        $this->assertTrue((bool) $record->is_visible_to_patient);

        $audit = AuditLog::query()
            ->where('action', 'medical_record.report_ready')
            ->where('auditable_id', $record->id)
            ->latest('id')
            ->first();

        $this->assertNotNull($audit);
        $this->assertSame('pending_provider', $audit->new_values['notification_status'] ?? null);

        // Patient can now see and download the published report.
        $this->actingAs($patient, 'patient');

        $this->get('/panel/records')->assertOk()->assertSee('report-2.pdf');

        $signed = URL::temporarySignedRoute(
            'patient.records.download',
            now()->addMinutes(15),
            ['record' => $record->id, 'file' => $report->id],
        );

        $this->get($signed)->assertOk();
    }

    public function test_new_uploads_start_as_draft_and_infer_category_from_mime(): void
    {
        [$admin, , $record] = $this->makeRecordPatientAdmin();

        $pdfContent = "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF\n";
        $pngContent = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=');

        $response = $this->actingAs($admin, 'staff')->post(route('admin.medical-records.files.store', $record), [
            'files' => [
                UploadedFile::fake()->createWithContent('upload-scan.png', $pngContent),
                UploadedFile::fake()->createWithContent('upload-report.pdf', $pdfContent),
            ],
        ]);

        $response->assertRedirect(route('admin.medical-records.show', $record));

        $files = MedicalRecordFile::query()->where('medical_record_id', $record->id)->orderBy('id')->get();
        $this->assertCount(2, $files);

        $byName = $files->keyBy('original_name');

        $this->assertSame('draft', $byName['upload-scan.png']->publication_status);
        $this->assertSame('image', $byName['upload-scan.png']->file_category);

        $this->assertSame('draft', $byName['upload-report.pdf']->publication_status);
        $this->assertSame('report', $byName['upload-report.pdf']->file_category);
    }

    // ---------------------------------------------------------------------
    // A-01 + A-02: OTP transaction separation, failure compensation, lock
    // ---------------------------------------------------------------------

    public function test_a01_otp_row_is_committed_before_sms_and_failed_sms_compensates_without_burning_cooldown(): void
    {
        $patient = $this->makePatient(['phone' => '09121234567']);
        $rowCommittedBeforeSms = false;

        $this->mock(SmsService::class, function ($mock) use (&$rowCommittedBeforeSms): void {
            $mock->shouldReceive('sendOtp')->twice()->andReturnUsing(
                function (string $phone, string $code) use (&$rowCommittedBeforeSms): array {
                    // A-01: the OTP row must already be committed/readable when SMS is sent.
                    $rowCommittedBeforeSms = OtpCode::query()
                        ->where('phone', $phone)
                        ->whereNull('consumed_at')
                        ->exists();

                    return [
                        'ok' => false,
                        'driver' => 'log',
                        'provider_message_id' => null,
                        'error' => SmsService::ERROR_NOT_CONFIGURED,
                    ];
                },
                function (string $phone, string $code): array {
                    return [
                        'ok' => true,
                        'driver' => 'log',
                        'provider_message_id' => 'test-1',
                        'error' => null,
                    ];
                },
            );
        });

        // First attempt: SMS fails -> honest error, row compensated (consumed).
        $first = $this->post('/panel/login/otp', ['phone' => '09121234567']);

        $first->assertRedirect(route('patient.auth.login'));
        $first->assertSessionHas('error');
        $this->assertStringContainsString(SmsService::ERROR_NOT_CONFIGURED, (string) session('error'));

        $this->assertTrue($rowCommittedBeforeSms, 'OTP row must be committed BEFORE the SMS call (A-01).');

        $failedOtp = OtpCode::query()->where('phone', '09121234567')->latest('id')->first();
        $this->assertNotNull($failedOtp);
        $this->assertNotNull($failedOtp->consumed_at, 'Failed SMS must compensate by consuming the OTP row.');
        $this->assertSame(0, OtpCode::query()->where('phone', '09121234567')->whereNull('consumed_at')->count());

        // Second attempt immediately (well inside 60s): must NOT be blocked by cooldown.
        $second = $this->post('/panel/login/otp', ['phone' => '09121234567']);

        $second->assertRedirect(route('patient.auth.login'));
        $second->assertSessionHas('success');
        $this->assertStringNotContainsString('صبر کنید', (string) session('success'));

        $this->assertSame(1, OtpCode::query()->where('phone', '09121234567')->whereNull('consumed_at')->count());
        $this->assertTrue(session()->has('patient_otp_phone'));
        $this->assertSame('09121234567', session('patient_otp_phone'));
    }

    public function test_a02_otp_send_lock_returns_graceful_warning_when_busy(): void
    {
        $this->makePatient(['phone' => '09121234568']);

        $lock = Cache::lock('otp_send:09121234568', 10);
        $this->assertTrue($lock->get(), 'Test must own the otp_send lock first.');

        try {
            $response = $this->post('/panel/login/otp', ['phone' => '09121234568']);

            $response->assertRedirect(route('patient.auth.login'));
            $response->assertSessionHas('warning');
            $this->assertStringContainsString('در حال انجام', (string) session('warning'));

            $this->assertSame(0, OtpCode::query()->where('phone', '09121234568')->count());
        } finally {
            $lock->release();
        }
    }

    public function test_a05_wrong_disambiguation_does_not_burn_wrong_otp_code_attempts(): void
    {
        $p1 = $this->makePatient(['phone' => '09121234569', 'national_code' => '0011223344', 'patient_code' => 'P-100']);
        $p2 = $this->makePatient(['phone' => '09121234569', 'national_code' => '0099887766', 'patient_code' => 'P-200']);

        // Create a known code directly so we can compute the correct hash.
        $code = '123456';
        $hash = hash_hmac('sha256', $code, (string) config('app.key'));

        $otp = OtpCode::query()->create([
            'phone' => '09121234569',
            'purpose' => 'login',
            'code_hash' => $hash,
            'attempts' => 0,
            'expires_at' => now()->addMinutes(2),
        ]);

        $this->withSession(['patient_otp_phone' => '09121234569']);

        // Correct OTP code, but wrong national_last4 -> clean disambiguation error,
        // attempts must remain 0 (A-05).
        $wrong = $this->post('/panel/login/verify', [
            'code' => $code,
            'national_last4' => '0000',
        ]);

        $wrong->assertRedirect(route('patient.auth.login'));
        $wrong->assertSessionHas('error');

        $otp->refresh();
        $this->assertSame(0, (int) $otp->attempts, 'Disambiguation failure must NOT burn OTP attempts.');
        $this->assertNull($otp->consumed_at);

        // Wrong OTP code itself DOES burn an attempt (single-record brute-force limit intact).
        $wrongCode = $this->post('/panel/login/verify', [
            'code' => '999999',
            'national_last4' => '3344',
        ]);

        $wrongCode->assertRedirect(route('patient.auth.login'));
        $wrongCode->assertSessionHas('error');
        $otp->refresh();
        $this->assertSame(1, (int) $otp->attempts);

        // Correct code + correct last4 now logs in the right patient.
        $right = $this->post('/panel/login/verify', [
            'code' => $code,
            'national_last4' => '3344',
        ]);

        $right->assertRedirect(route('patient.dashboard'));
        $this->assertAuthenticatedAs($p1, 'patient');
        $this->assertNotSame($p1->id, $p2->id);

        $otp->refresh();
        $this->assertNotNull($otp->consumed_at);
    }

    public function test_a06_prune_expired_otps_command_deletes_old_expired_and_consumed_rows(): void
    {
        $oldExpired = OtpCode::query()->create([
            'phone' => '09120000001',
            'purpose' => 'login',
            'code_hash' => 'x',
            'attempts' => 0,
            'expires_at' => now()->subHours(30),
        ]);

        $oldConsumed = OtpCode::query()->create([
            'phone' => '09120000002',
            'purpose' => 'login',
            'code_hash' => 'y',
            'attempts' => 1,
            'expires_at' => now()->subHours(30)->addMinutes(2),
            'consumed_at' => now()->subHours(30),
        ]);

        $fresh = OtpCode::query()->create([
            'phone' => '09120000003',
            'purpose' => 'login',
            'code_hash' => 'z',
            'attempts' => 0,
            'expires_at' => now()->addMinutes(2),
        ]);

        $recentConsumed = OtpCode::query()->create([
            'phone' => '09120000004',
            'purpose' => 'login',
            'code_hash' => 'w',
            'attempts' => 0,
            'expires_at' => now()->addMinutes(2),
            'consumed_at' => now()->subMinutes(5),
        ]);

        $this->artisan('taban:prune-expired-otps', ['--hours' => 24])
            ->expectsOutputToContain('Pruned expired/consumed OTP rows: 2')
            ->assertSuccessful();

        $remaining = OtpCode::query()->pluck('id')->all();

        $this->assertNotContains($oldExpired->id, $remaining);
        $this->assertNotContains($oldConsumed->id, $remaining);
        $this->assertContains($fresh->id, $remaining);
        $this->assertContains($recentConsumed->id, $remaining);
    }

    // ---------------------------------------------------------------------
    // D-01 + D-02: booking audit inside transaction + idempotency_key
    // ---------------------------------------------------------------------

    public function test_d01_d02_booking_audit_is_inside_transaction_and_duplicate_idempotency_key_returns_same_appointment(): void
    {
        $this->setClinicSetting('online_booking_enabled', '1');
        $this->setClinicSetting('payment_mode', 'full_price');

        [$branch, $service] = $this->makeBranchAndService();
        $patient = $this->makePatient();

        $slot = Carbon::now()->addDay()->setTime(10, 0)->format('Y-m-d H:i');
        $payload = $this->bookingPayload($branch, $service, $slot);

        $this->actingAs($patient, 'patient');

        $first = $this->withHeader('Idempotency-Key', 'booking-key-abc-123')
            ->post('/panel/appointments', $payload);

        $first->assertSessionHasNoErrors();
        $first->assertRedirect(route('patient.payments.index'));

        $this->assertSame(1, Appointment::query()->count());
        $this->assertSame(1, Payment::query()->count());

        $appointment = Appointment::query()->firstOrFail();
        $this->assertSame('booking-key-abc-123', $appointment->idempotency_key);

        // D-01: the audit row exists for the committed appointment.
        $this->assertSame(1, AuditLog::query()->where('action', 'appointment.booked_online')->count());

        // D-02: exact duplicate submission returns the SAME appointment.
        $second = $this->withHeader('Idempotency-Key', 'booking-key-abc-123')
            ->post('/panel/appointments', $payload);

        $second->assertRedirect(route('patient.payments.index'));
        $second->assertSessionHas('success');

        $this->assertSame(1, Appointment::query()->count(), 'Duplicate idempotency_key must NOT create a second appointment.');
        $this->assertSame(1, Payment::query()->count());
        $this->assertSame(1, AuditLog::query()->where('action', 'appointment.booked_online')->count());
    }

    public function test_d01_rolled_back_booking_leaves_no_audit_row(): void
    {
        $this->setClinicSetting('online_booking_enabled', '1');

        [$branch, $service] = $this->makeBranchAndService();
        $patient = $this->makePatient();

        $slot = Carbon::now()->addDay()->setTime(11, 0)->format('Y-m-d H:i');

        // Force a failure AFTER the audit row is written inside the transaction:
        // a form-answer insert failure rolls the whole booking back.
        \App\Models\AppointmentFormAnswer::creating(function (): void {
            throw new \RuntimeException('forced-form-answer-failure');
        });

        $this->actingAs($patient, 'patient');

        $response = $this->post('/panel/appointments', $this->bookingPayload($branch, $service, $slot));

        $response->assertStatus(500);

        $this->assertSame(0, Appointment::query()->count());
        $this->assertSame(0, AuditLog::query()->where('action', 'appointment.booked_online')->count());
    }

    // ---------------------------------------------------------------------
    // D-05 / D-06 / D-07: fresh locked models + fresh duration
    // ---------------------------------------------------------------------

    public function test_d06_booking_uses_fresh_duration_from_locked_service_not_prelock_object(): void
    {
        $this->setClinicSetting('online_booking_enabled', '1');

        [$branch, $service] = $this->makeBranchAndService(['duration_minutes' => 30]);
        $patient = $this->makePatient();

        // Simulate a concurrent duration edit landing right after the controller's
        // pre-lock read: the pre-lock object says 30 min, the locked DB row says 45.
        $mutated = false;
        Service::retrieved(function (Service $retrieved) use (&$mutated, $service): void {
            if (! $mutated && (int) $retrieved->id === (int) $service->id && (int) $retrieved->duration_minutes === 30) {
                $mutated = true;
                DB::table('services')->where('id', $service->id)->update(['duration_minutes' => 45]);
            }
        });

        $start = Carbon::now()->addDay()->setTime(12, 0);
        $payload = $this->bookingPayload($branch, $service, $start->format('Y-m-d H:i'));

        $this->actingAs($patient, 'patient');

        $response = $this->post('/panel/appointments', $payload);
        $response->assertSessionHasNoErrors();

        $this->assertTrue($mutated, 'The service duration mutation hook must have fired.');

        $appointment = Appointment::query()->firstOrFail();
        $this->assertSame(45, (int) $appointment->starts_at->diffInMinutes($appointment->ends_at));
        $this->assertTrue($appointment->ends_at->equalTo($start->copy()->addMinutes(45)));
    }

    public function test_d05_d07_lock_helper_returns_fresh_locked_models_and_throws_domain_error_for_inactive_service(): void
    {
        [$branch, $service] = $this->makeBranchAndService();
        $patient = $this->makePatient();

        $helper = app(BookingLockHelper::class);

        $locked = DB::transaction(function () use ($helper, $patient, $service): array {
            return $helper->lockBookingResources((int) $patient->id, (int) $service->id);
        });

        $this->assertInstanceOf(Patient::class, $locked['patient']);
        $this->assertInstanceOf(Service::class, $locked['service']);
        $this->assertSame((int) $service->id, (int) $locked['service']->id);
        $this->assertArrayHasKey('devices', $locked);
        $this->assertArrayHasKey('doctor_profiles', $locked);

        $service->update(['is_active' => false]);

        $this->expectException(BookingDomainException::class);
        $this->expectExceptionMessage('خدمت انتخاب‌شده فعال نیست.');

        DB::transaction(function () use ($helper, $patient, $service): void {
            $helper->lockBookingResources((int) $patient->id, (int) $service->id);
        });
    }

    public function test_admin_booking_with_inactive_service_returns_validation_error_not_500(): void
    {
        [$branch, $service] = $this->makeBranchAndService();
        $patient = $this->makePatient();
        $admin = $this->makeStaff('admin');

        // Deactivate the service after validation; the locked row is inactive.
        $service->update(['is_active' => false]);

        $response = $this->actingAs($admin, 'staff')->from('/admin/appointments/create')->post('/admin/appointments', [
            'patient_id' => $patient->id,
            'service_id' => $service->id,
            'clinic_branch_id' => $branch->id,
            'booking_date' => Carbon::now()->addDay()->format('Y-m-d'),
            'start_time' => '09:00',
            'booking_source' => 'phone',
            'initial_status' => AppointmentStatus::CONFIRMED->value,
        ]);

        $response->assertSessionHasErrors('service_id');
        $this->assertSame(0, Appointment::query()->count());
    }

    // ---------------------------------------------------------------------
    // J-02: prescription file deletion deferred to DB::afterCommit
    // ---------------------------------------------------------------------

    public function test_j02_prescription_file_deletion_is_deferred_until_transaction_commits(): void
    {
        Storage::fake('private');

        [$branch, $service] = $this->makeBranchAndService();
        $patient = $this->makePatient();

        $path = 'referrals/' . $patient->id . '/rx-1.pdf';
        Storage::disk('private')->put($path, 'prescription-pdf');

        $appointment = Appointment::query()->create([
            'booking_code' => 'RXL-' . random_int(100000, 999999),
            'patient_id' => $patient->id,
            'service_id' => $service->id,
            'clinic_branch_id' => $branch->id,
            'starts_at' => now()->addDays(2),
            'ends_at' => now()->addDays(2)->addMinutes(30),
            'status' => AppointmentStatus::CONFIRMED,
            'booking_source' => 'website',
            'referral_file_path' => $path,
            'confirmed_at' => now(),
        ]);

        $cancellations = app(AppointmentCancellationService::class);

        // 1) Rolled back transaction (or outer rollback) must NOT delete the live file.
        try {
            DB::transaction(function () use ($cancellations, $appointment): void {
                $cancellations->cancel($appointment, [
                    'reason' => 'forced-rollback-test',
                    'delete_referral_file' => true,
                ]);

                throw new \RuntimeException('force-outer-rollback');
            });
        } catch (\RuntimeException $exception) {
            if ($exception->getMessage() !== 'force-outer-rollback') {
                throw $exception;
            }
        }

        $this->assertTrue(
            Storage::disk('private')->exists($path),
            'J-02: a rolled-back cancellation must never delete the prescription file.'
        );
        $this->assertSame(AppointmentStatus::CONFIRMED, $appointment->fresh()->status);
        $this->assertSame($path, $appointment->fresh()->referral_file_path);

        // 2) A real committed cancellation deletes the file after commit.
        $outcome = $cancellations->cancel($appointment->fresh(), [
            'reason' => 'real-cancel-test',
            'delete_referral_file' => true,
        ]);

        $this->assertTrue((bool) ($outcome['cancelled'] ?? false));
        $this->assertSame(AppointmentStatus::CANCELLED, $appointment->fresh()->status);
        $this->assertNull($appointment->fresh()->referral_file_path);
        $this->assertFalse(
            Storage::disk('private')->exists($path),
            'J-02: prescription file must be deleted once the cancellation transaction commits.'
        );
    }
}
