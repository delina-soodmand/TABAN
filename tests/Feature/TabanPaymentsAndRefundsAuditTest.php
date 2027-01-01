<?php

namespace Tests\Feature;

use App\Enums\AppointmentStatus;
use App\Enums\PaymentStatus;
use App\Enums\RefundStatus;
use App\Models\Appointment;
use App\Models\AuditLog;
use App\Models\ClinicBranch;
use App\Models\Patient;
use App\Models\Payment;
use App\Models\PaymentAttempt;
use App\Models\Refund;
use App\Models\Role;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\StaffUser;
use App\Services\Payments\PaymentGatewayManager;
use App\Support\ClinicSettings;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * TABAN v2 — Track 1 audit test suite:
 *   J-01 session-independent callback
 *   C-03 never blindly trust Status=NOK
 *   C-01 / C-02 unique authority + PaymentAttempt idempotency
 *   H-01 / H-02 over-refund blocked + duplicate request_token idempotent
 *   H-03 / H-04 invalid refund transitions rejected
 *   J-03 reconciliation command
 *   C-04 bounded/whitelisted gateway payload storage
 */
class TabanPaymentsAndRefundsAuditTest extends TestCase
{
    use RefreshDatabase;

    private int $seq = 0;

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

    private function enableLiveGateway(string $merchantId = '11111111-2222-3333-4444-555555555555'): void
    {
        config([
            'payment.sandbox' => false,
            'payment.zarinpal.merchant_id' => $merchantId,
            'payment.zarinpal.base_url' => 'https://payment.zarinpal.com',
            'payment.zarinpal.timeout_seconds' => 5,
            'payment.zarinpal.connect_timeout_seconds' => 2,
        ]);
    }

    private function makeStaff(string $roleName = 'admin', array $overrides = []): StaffUser
    {
        $this->seq++;

        $staff = StaffUser::query()->create([
            'name' => $overrides['name'] ?? 'کاربر تست',
            'phone' => $overrides['phone'] ?? ('0912' . str_pad((string) (3000000 + $this->seq), 7, '0', STR_PAD_LEFT)),
            'email' => $overrides['email'] ?? ('staff' . $this->seq . '@example.com'),
            'password' => $overrides['password'] ?? 'Password123!',
            'is_active' => $overrides['is_active'] ?? true,
        ]);

        $role = Role::query()->where('name', $roleName)->firstOrFail();
        $staff->roles()->sync([$role->id]);

        return $staff->fresh();
    }

    private function makePatient(array $overrides = []): Patient
    {
        $this->seq++;

        return Patient::query()->create([
            'first_name' => $overrides['first_name'] ?? 'سارا',
            'last_name' => $overrides['last_name'] ?? 'احمدی',
            'national_code' => $overrides['national_code'] ?? null,
            'is_foreign' => $overrides['is_foreign'] ?? false,
            'passport_number' => $overrides['passport_number'] ?? null,
            'phone' => $overrides['phone'] ?? ('0913' . str_pad((string) (4000000 + $this->seq), 7, '0', STR_PAD_LEFT)),
            'gender' => 'female',
        ]);
    }

    private function makeBranchAndService(array $serviceOverrides = []): array
    {
        $this->seq++;
        $suffix = (string) (10000 + $this->seq);

        $branch = ClinicBranch::query()->create([
            'name' => 'شعبه مرکزی',
            'code' => 'BR-' . $suffix,
            'is_active' => true,
        ]);

        $category = ServiceCategory::query()->create([
            'name' => 'تصویربرداری ' . $suffix,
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

    private function makeAppointment(Patient $patient, Service $service, ClinicBranch $branch, array $overrides = []): Appointment
    {
        $this->seq++;

        return Appointment::query()->create(array_merge([
            'booking_code' => 'TST-' . (100000 + $this->seq),
            'patient_id' => $patient->id,
            'service_id' => $service->id,
            'clinic_branch_id' => $branch->id,
            'starts_at' => now()->addDays(2),
            'ends_at' => now()->addDays(2)->addMinutes(30),
            'status' => AppointmentStatus::PENDING,
            'booking_source' => 'website',
            'service_price_snapshot' => 1000000,
            'discount_percent' => 0,
            'discount_amount' => 0,
            'final_price_snapshot' => 1000000,
            'deposit_snapshot' => 0,
            'currency' => 'IRR',
            'hold_expires_at' => now()->addMinutes(15),
        ], $overrides));
    }

    private function makePayment(Appointment $appointment, array $overrides = []): Payment
    {
        return Payment::query()->create(array_merge([
            'appointment_id' => $appointment->id,
            'gateway' => 'zarinpal',
            'authority' => null,
            'amount' => 1000000,
            'currency' => 'IRR',
            'type' => 'full',
            'payment_method' => 'gateway',
            'status' => PaymentStatus::PENDING->value,
        ], $overrides));
    }

    private function verifyFake(int $amount = 1000000, string $refId = '201123456'): array
    {
        return [
            'data' => [
                'code' => 100,
                'ref_id' => $refId,
                'amount' => $amount,
                'card_pan' => '502229******1234',
                'message' => 'Paid',
            ],
            'errors' => [],
        ];
    }

    // ---------------------------------------------------------------------
    // J-01 — Session-independent callback
    // ---------------------------------------------------------------------

    public function test_j01_callback_route_is_outside_auth_and_succeeds_without_any_patient_session(): void
    {
        $route = collect(Route::getRoutes())->first(static fn ($r): bool => $r->getName() === 'patient.payments.callback');
        $this->assertNotNull($route, 'patient.payments.callback route must exist.');

        $middleware = $route->gatherMiddleware();
        $this->assertNotContains('auth:patient', $middleware);
        $this->assertNotContains('patient.session', $middleware);
        $this->assertContains('throttle:30,1', $middleware);

        $payRoute = collect(Route::getRoutes())->first(static fn ($r): bool => $r->getName() === 'patient.payments.pay');
        $this->assertNotNull($payRoute);
        $this->assertContains('POST', $payRoute->methods());
        $this->assertContains('auth:patient', $payRoute->gatherMiddleware());

        $patient = $this->makePatient();
        [$branch, $service] = $this->makeBranchAndService();
        $appointment = $this->makeAppointment($patient, $service, $branch);
        $payment = $this->makePayment($appointment, ['authority' => 'AUTHORITY-J01-0001']);

        $this->enableLiveGateway();
        Http::fake([
            '*/pg/v4/payment/verify.json' => Http::response($this->verifyFake(1000000, '201J01REF'), 200),
        ]);

        // Absolutely no patient session / actingAs here.
        $this->assertGuest('patient');

        $response = $this->get('/panel/payments/callback?Authority=AUTHORITY-J01-0001&Status=OK');

        $response->assertOk();
        $response->assertSee('پرداخت با موفقیت انجام شد');
        $response->assertSee('بازگشت به ورود / پیگیری نوبت');
        $response->assertDontSee('مشاهده نوبت‌های من');

        $payment->refresh();
        $appointment->refresh();

        $this->assertSame(PaymentStatus::PAID, $payment->status);
        $this->assertSame('201J01REF', $payment->ref_id);
        $this->assertNotNull($payment->paid_at);
        $this->assertSame(AppointmentStatus::CONFIRMED, $appointment->status);
        $this->assertNotNull($appointment->confirmed_at);
        $this->assertNull($appointment->hold_expires_at);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'payment.paid',
            'auditable_type' => Payment::class,
            'auditable_id' => $payment->id,
        ]);
        $this->assertDatabaseHas('appointment_status_histories', [
            'appointment_id' => $appointment->id,
            'old_status' => AppointmentStatus::PENDING->value,
            'new_status' => AppointmentStatus::CONFIRMED->value,
        ]);

        Http::assertSent(static function ($request) use ($appointment): bool {
            return str_contains($request->url(), '/pg/v4/payment/verify.json')
                && (int) ($request['amount'] ?? 0) === 1000000
                && ($request['authority'] ?? null) === 'AUTHORITY-J01-0001';
        });
    }

    public function test_j01_already_paid_callback_is_idempotent_for_guest_and_logged_in_patient_gets_appointments_button(): void
    {
        $patient = $this->makePatient();
        [$branch, $service] = $this->makeBranchAndService();
        $appointment = $this->makeAppointment($patient, $service, $branch, [
            'status' => AppointmentStatus::CONFIRMED,
            'confirmed_at' => now(),
            'hold_expires_at' => null,
        ]);
        $payment = $this->makePayment($appointment, [
            'authority' => 'AUTHORITY-J01-0002',
            'status' => PaymentStatus::PAID->value,
            'paid_at' => now(),
            'ref_id' => 'REF-ALREADY-PAID',
        ]);

        $this->enableLiveGateway();
        Http::fake();

        // Guest: no gateway call, clean result view.
        $guest = $this->get('/panel/payments/callback?Authority=AUTHORITY-J01-0002&Status=OK');
        $guest->assertOk();
        $guest->assertSee('قبلاً با موفقیت انجام شده است');
        $guest->assertSee('بازگشت به ورود / پیگیری نوبت');
        Http::assertNothingSent();

        // Logged-in owner: shows the appointments/payments buttons.
        $loggedIn = $this->actingAs($patient, 'patient')
            ->get('/panel/payments/callback?Authority=AUTHORITY-J01-0002&Status=OK');
        $loggedIn->assertOk();
        $loggedIn->assertSee('مشاهده نوبت‌های من');
        $loggedIn->assertSee('پرداخت‌ها و استرداد');
        Http::assertNothingSent();
    }

    // ---------------------------------------------------------------------
    // C-03 — Never blindly accept Status=NOK
    // ---------------------------------------------------------------------

    public function test_c03_status_nok_still_verifies_with_gateway_and_marks_paid_when_gateway_confirms(): void
    {
        $patient = $this->makePatient();
        [$branch, $service] = $this->makeBranchAndService();
        $appointment = $this->makeAppointment($patient, $service, $branch);
        $payment = $this->makePayment($appointment, ['authority' => 'AUTHORITY-C03-PAID']);

        $this->enableLiveGateway();
        Http::fake([
            '*/pg/v4/payment/verify.json' => Http::response($this->verifyFake(1000000, '201C03REF'), 200),
        ]);

        $response = $this->get('/panel/payments/callback?Authority=AUTHORITY-C03-PAID&Status=NOK');

        $response->assertOk();
        $response->assertSee('پرداخت با موفقیت انجام شد');

        $payment->refresh();
        $appointment->refresh();

        $this->assertSame(PaymentStatus::PAID, $payment->status);
        $this->assertSame('201C03REF', $payment->ref_id);
        $this->assertSame(AppointmentStatus::CONFIRMED, $appointment->status);
        $this->assertDatabaseHas('audit_logs', ['action' => 'payment.paid', 'auditable_id' => $payment->id]);
        $this->assertDatabaseMissing('audit_logs', ['action' => 'payment.failed', 'auditable_id' => $payment->id]);

        // The gateway verify endpoint WAS called even though the browser said NOK.
        Http::assertSentCount(1);
    }

    public function test_c03_status_nok_with_ambiguous_gateway_error_stays_pending_unknown_and_never_cancels(): void
    {
        $patient = $this->makePatient();
        [$branch, $service] = $this->makeBranchAndService();
        $appointment = $this->makeAppointment($patient, $service, $branch);
        $payment = $this->makePayment($appointment, ['authority' => 'AUTHORITY-C03-UNKNOWN']);

        $this->enableLiveGateway();
        Http::fake([
            '*/pg/v4/payment/verify.json' => Http::response(['errors' => ['message' => 'upstream down']], 503),
        ]);

        $response = $this->get('/panel/payments/callback?Authority=AUTHORITY-C03-UNKNOWN&Status=NOK');

        $response->assertOk();
        $response->assertSee('در حال بررسی');

        $payment->refresh();
        $appointment->refresh();

        $this->assertSame(PaymentStatus::PENDING, $payment->status);
        $this->assertSame(AppointmentStatus::PENDING, $appointment->status);
        $this->assertNotNull($appointment->hold_expires_at);
        $this->assertDatabaseHas('audit_logs', ['action' => 'payment.verify_unknown', 'auditable_id' => $payment->id]);
        $this->assertDatabaseMissing('audit_logs', ['action' => 'payment.failed', 'auditable_id' => $payment->id]);
        Http::assertSentCount(1);
    }

    public function test_c03_status_nok_with_definitive_gateway_decline_marks_failed_and_cancels_only_a_pending_hold(): void
    {
        $patient = $this->makePatient();
        [$branch, $service] = $this->makeBranchAndService();
        $appointment = $this->makeAppointment($patient, $service, $branch);
        $payment = $this->makePayment($appointment, ['authority' => 'AUTHORITY-C03-FAILED']);

        $this->enableLiveGateway();
        Http::fake([
            '*/pg/v4/payment/verify.json' => Http::response([
                'data' => [],
                'errors' => ['code' => -51, 'message' => 'payment not found'],
            ], 422),
        ]);

        $response = $this->get('/panel/payments/callback?Authority=AUTHORITY-C03-FAILED&Status=NOK');

        $response->assertOk();
        $response->assertSee('پرداخت ناموفق بود یا از سوی شما لغو شد');

        $payment->refresh();
        $appointment->refresh();

        $this->assertSame(PaymentStatus::FAILED, $payment->status);
        $this->assertSame(AppointmentStatus::CANCELLED, $appointment->status);
        $this->assertSame('payment_failed', $appointment->cancellation_reason);
        $this->assertDatabaseHas('audit_logs', ['action' => 'payment.failed', 'auditable_id' => $payment->id]);
    }

    // ---------------------------------------------------------------------
    // C-01 / C-02 — unique authority + PaymentAttempt idempotency
    // ---------------------------------------------------------------------

    public function test_c01_payment_and_attempt_authorities_are_database_unique(): void
    {
        $patient = $this->makePatient();
        [$branch, $service] = $this->makeBranchAndService();
        $appointment = $this->makeAppointment($patient, $service, $branch);

        $this->makePayment($appointment, ['authority' => 'AUTHORITY-UNIQUE-0001']);

        $paymentDuplicateThrew = false;

        try {
            $this->makePayment($appointment, ['authority' => 'AUTHORITY-UNIQUE-0001']);
        } catch (QueryException) {
            $paymentDuplicateThrew = true;
        }

        $this->assertTrue($paymentDuplicateThrew, 'payments.authority must be UNIQUE.');

        $first = PaymentAttempt::query()->create([
            'payment_id' => 1,
            'idempotency_key' => 'attempt-key-1',
            'gateway' => 'zarinpal',
            'authority' => 'ATTEMPT-UNIQUE-0001',
            'amount' => 1000000,
            'status' => PaymentAttempt::STATUS_PENDING,
        ]);

        $attemptDuplicateThrew = false;

        try {
            PaymentAttempt::query()->create([
                'payment_id' => 1,
                'idempotency_key' => 'attempt-key-2',
                'gateway' => 'zarinpal',
                'authority' => 'ATTEMPT-UNIQUE-0001',
                'amount' => 1000000,
                'status' => PaymentAttempt::STATUS_PENDING,
            ]);
        } catch (QueryException) {
            $attemptDuplicateThrew = true;
        }

        $this->assertTrue($attemptDuplicateThrew, 'payment_attempts.authority must be UNIQUE.');

        $keyDuplicateThrew = false;

        try {
            PaymentAttempt::query()->create([
                'payment_id' => 1,
                'idempotency_key' => 'attempt-key-1',
                'gateway' => 'zarinpal',
                'authority' => 'ATTEMPT-UNIQUE-0002',
                'amount' => 1000000,
                'status' => PaymentAttempt::STATUS_PENDING,
            ]);
        } catch (QueryException) {
            $keyDuplicateThrew = true;
        }

        $this->assertTrue($keyDuplicateThrew, 'payment_attempts.idempotency_key must be UNIQUE.');
        $this->assertSame(1, PaymentAttempt::query()->count());
        $this->assertNotNull($first->id);
    }

    public function test_c02_pay_creates_attempt_before_gateway_and_reuses_it_on_double_submit(): void
    {
        $patient = $this->makePatient();
        [$branch, $service] = $this->makeBranchAndService();
        $appointment = $this->makeAppointment($patient, $service, $branch);
        $payment = $this->makePayment($appointment);

        $this->enableLiveGateway();
        Http::fake([
            '*/pg/v4/payment/request.json' => Http::response([
                'data' => ['code' => 100, 'authority' => 'AUTHORITY-C02-REUSE', 'message' => 'ok'],
                'errors' => [],
            ], 200),
        ]);

        $first = $this->actingAs($patient, 'patient')->post('/panel/payments/' . $payment->id . '/pay', [
            'idempotency_key' => 'form-token-abc',
        ]);

        $first->assertRedirect('https://payment.zarinpal.com/pg/StartPay/AUTHORITY-C02-REUSE');

        $payment->refresh();

        $this->assertSame('AUTHORITY-C02-REUSE', $payment->authority);
        $this->assertSame(1, PaymentAttempt::query()->where('payment_id', $payment->id)->count());

        $attempt = PaymentAttempt::query()->where('payment_id', $payment->id)->firstOrFail();
        $this->assertSame('AUTHORITY-C02-REUSE', $attempt->authority);
        $this->assertSame(PaymentAttempt::STATUS_PENDING, $attempt->status);
        $this->assertSame('form-token-abc', $attempt->idempotency_key);
        $this->assertSame('1000000', (string) $attempt->amount);

        // Stored request payload is whitelisted/bounded (C-04).
        $requestPayload = $payment->gateway_response['request'] ?? [];
        $this->assertNotEmpty($requestPayload);
        $this->assertSame([], array_diff(array_keys($requestPayload), PaymentGatewayManager::SAFE_RESPONSE_KEYS));

        Http::assertSentCount(1);

        // Duplicate submit of the SAME form (same idempotency token): reused attempt, no new gateway call.
        $second = $this->actingAs($patient, 'patient')->post('/panel/payments/' . $payment->id . '/pay', [
            'idempotency_key' => 'form-token-abc',
        ]);

        $second->assertRedirect('https://payment.zarinpal.com/pg/StartPay/AUTHORITY-C02-REUSE');
        Http::assertSentCount(1);
        $this->assertSame(1, PaymentAttempt::query()->where('payment_id', $payment->id)->count());

        // New page/form token while the attempt is still active: still reused.
        $third = $this->actingAs($patient, 'patient')->post('/panel/payments/' . $payment->id . '/pay', [
            'idempotency_key' => 'form-token-xyz',
        ]);

        $third->assertRedirect('https://payment.zarinpal.com/pg/StartPay/AUTHORITY-C02-REUSE');
        Http::assertSentCount(1);
        $this->assertSame(1, PaymentAttempt::query()->where('payment_id', $payment->id)->count());
    }

    public function test_c02_expired_attempt_is_replaced_by_a_new_authority_and_payment_updated(): void
    {
        $patient = $this->makePatient();
        [$branch, $service] = $this->makeBranchAndService();
        $appointment = $this->makeAppointment($patient, $service, $branch);
        $payment = $this->makePayment($appointment, ['authority' => 'AUTHORITY-OLD-EXPIRED']);

        PaymentAttempt::query()->create([
            'payment_id' => $payment->id,
            'idempotency_key' => 'old-key',
            'gateway' => 'zarinpal',
            'authority' => 'AUTHORITY-OLD-EXPIRED',
            'amount' => 1000000,
            'status' => PaymentAttempt::STATUS_PENDING,
            'expires_at' => now()->subMinute(),
        ]);

        $this->enableLiveGateway();
        Http::fake([
            '*/pg/v4/payment/request.json' => Http::response([
                'data' => ['code' => 100, 'authority' => 'AUTHORITY-NEW-FRESH', 'message' => 'ok'],
            ], 200),
        ]);

        $response = $this->actingAs($patient, 'patient')->post('/panel/payments/' . $payment->id . '/pay', [
            'idempotency_key' => 'new-key',
        ]);

        $response->assertRedirect('https://payment.zarinpal.com/pg/StartPay/AUTHORITY-NEW-FRESH');
        $this->assertSame('AUTHORITY-NEW-FRESH', $payment->fresh()->authority);
        $this->assertSame(2, PaymentAttempt::query()->where('payment_id', $payment->id)->count());
        Http::assertSentCount(1);
    }

    // ---------------------------------------------------------------------
    // H-01 / H-02 — refund creation: over-refund blocked + idempotent token
    // ---------------------------------------------------------------------

    public function test_h01_h02_refund_creation_blocks_over_refund_and_is_idempotent_per_request_token(): void
    {
        $staff = $this->makeStaff('admin');
        $patient = $this->makePatient();
        [$branch, $service] = $this->makeBranchAndService();
        $appointment = $this->makeAppointment($patient, $service, $branch, [
            'status' => AppointmentStatus::CONFIRMED,
            'confirmed_at' => now(),
            'hold_expires_at' => null,
        ]);
        $payment = $this->makePayment($appointment, [
            'status' => PaymentStatus::PAID->value,
            'paid_at' => now(),
            'amount' => 1000000,
            'ref_id' => 'REF-H01',
        ]);

        $this->actingAs($staff, 'staff');

        // 40,000 toman = 400,000 rials reserved as pending.
        $first = $this->post('/admin/payments/' . $payment->id . '/refunds', [
            'amount_toman' => '40000',
            'reason' => 'بازگشت وجه به درخواست بیمار',
            'request_token' => 'refund-token-1',
        ]);

        $first->assertRedirect();
        $first->assertSessionHas('success');

        $this->assertSame(1, Refund::query()->where('payment_id', $payment->id)->count());
        $refund = Refund::query()->where('payment_id', $payment->id)->firstOrFail();
        $this->assertSame('400000', (string) $refund->amount);
        $this->assertSame('refund-token-1', $refund->request_token);
        $this->assertSame(RefundStatus::PENDING, $refund->status);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'refund.created',
            'auditable_type' => Refund::class,
            'auditable_id' => $refund->id,
            'staff_user_id' => $staff->id,
        ]);

        // Duplicate submit with the same request_token: idempotent, no second row.
        $duplicate = $this->post('/admin/payments/' . $payment->id . '/refunds', [
            'amount_toman' => '40000',
            'reason' => 'بازگشت وجه به درخواست بیمار',
            'request_token' => 'refund-token-1',
        ]);

        $duplicate->assertRedirect();
        $duplicate->assertSessionHas('warning');
        $this->assertSame(1, Refund::query()->where('payment_id', $payment->id)->count());

        // Over-refund: remaining is 600,000 rials; 60,001 toman (600,010 rials) must be rejected.
        $over = $this->post('/admin/payments/' . $payment->id . '/refunds', [
            'amount_toman' => '60001',
            'reason' => 'استرداد بیش از مانده',
            'request_token' => 'refund-token-2',
        ]);

        $over->assertSessionHasErrors('amount_toman');
        $this->assertSame(1, Refund::query()->where('payment_id', $payment->id)->count());
        $this->assertStringContainsString('60,000', (string) session('errors')->first('amount_toman'));

        // Exact remaining 60,000 toman (600,000 rials) is accepted.
        $exact = $this->post('/admin/payments/' . $payment->id . '/refunds', [
            'amount_toman' => '60000',
            'reason' => 'تکمیل استرداد',
            'request_token' => 'refund-token-3',
        ]);

        $exact->assertRedirect();
        $exact->assertSessionHas('success');
        $this->assertSame(2, Refund::query()->where('payment_id', $payment->id)->count());

        // Nothing left to refund.
        $nothing = $this->post('/admin/payments/' . $payment->id . '/refunds', [
            'amount_toman' => '1',
            'reason' => 'یک تومان اضافه',
            'request_token' => 'refund-token-4',
        ]);

        $nothing->assertSessionHasErrors('amount_toman');
        $this->assertSame(2, Refund::query()->where('payment_id', $payment->id)->count());

        // Same request_token reused for a DIFFERENT payment is rejected.
        $otherAppointment = $this->makeAppointment($patient, $service, $branch, [
            'status' => AppointmentStatus::CONFIRMED,
            'confirmed_at' => now(),
            'hold_expires_at' => null,
        ]);
        $otherPayment = $this->makePayment($otherAppointment, [
            'status' => PaymentStatus::PAID->value,
            'paid_at' => now(),
            'amount' => 500000,
        ]);

        $crossToken = $this->post('/admin/payments/' . $otherPayment->id . '/refunds', [
            'amount_toman' => '1000',
            'reason' => 'توکن تکراری از پرداخت دیگر',
            'request_token' => 'refund-token-1',
        ]);

        $crossToken->assertSessionHasErrors('request_token');
        $this->assertSame(0, Refund::query()->where('payment_id', $otherPayment->id)->count());
    }

    // ---------------------------------------------------------------------
    // H-03 / H-04 — refund state machine + integer totals
    // ---------------------------------------------------------------------

    public function test_h03_h04_refund_state_machine_rejects_invalid_transitions_and_recomputes_payment_integer_totals(): void
    {
        $staff = $this->makeStaff('admin');
        $patient = $this->makePatient();
        [$branch, $service] = $this->makeBranchAndService();
        $appointment = $this->makeAppointment($patient, $service, $branch, [
            'status' => AppointmentStatus::CONFIRMED,
            'confirmed_at' => now(),
            'hold_expires_at' => null,
        ]);
        $payment = $this->makePayment($appointment, [
            'status' => PaymentStatus::PAID->value,
            'paid_at' => now(),
            'amount' => 1000000,
            'ref_id' => 'REF-H03',
        ]);

        $this->actingAs($staff, 'staff');

        $this->post('/admin/payments/' . $payment->id . '/refunds', [
            'amount_toman' => '40000',
            'reason' => 'استرداد اول',
            'request_token' => 'state-token-1',
        ])->assertSessionHas('success');

        $refund = Refund::query()->where('payment_id', $payment->id)->firstOrFail();

        // pending -> processed (valid).
        $processed = $this->patch('/admin/refunds/' . $refund->id, ['status' => 'processed']);
        $processed->assertRedirect();
        $processed->assertSessionHas('success');

        $this->assertSame(RefundStatus::PROCESSED, $refund->fresh()->status);
        $this->assertNotNull($refund->fresh()->processed_at);
        $this->assertSame(PaymentStatus::PARTIALLY_REFUNDED, $payment->fresh()->status);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'refund.processed',
            'auditable_id' => $refund->id,
            'staff_user_id' => $staff->id,
        ]);

        // processed -> failed (invalid, terminal state).
        $invalid = $this->patch('/admin/refunds/' . $refund->id, ['status' => 'failed']);
        $invalid->assertRedirect();
        $invalid->assertSessionHas('error');
        $this->assertStringContainsString('مجاز نیست', (string) session('error'));

        $this->assertSame(RefundStatus::PROCESSED, $refund->fresh()->status);
        $this->assertSame(PaymentStatus::PARTIALLY_REFUNDED, $payment->fresh()->status);
        $this->assertDatabaseMissing('audit_logs', [
            'action' => 'refund.failed',
            'auditable_id' => $refund->id,
        ]);

        // Finish the second half: 600,000 rials (60,000 toman) -> payment fully refunded.
        $this->post('/admin/payments/' . $payment->id . '/refunds', [
            'amount_toman' => '60000',
            'reason' => 'استرداد دوم',
            'request_token' => 'state-token-2',
        ])->assertSessionHas('success');

        $second = Refund::query()
            ->where('payment_id', $payment->id)
            ->where('request_token', 'state-token-2')
            ->firstOrFail();

        // pending -> failed (valid); releases its reservation and keeps payment partially_refunded.
        $failed = $this->patch('/admin/refunds/' . $second->id, ['status' => 'failed']);
        $failed->assertRedirect();
        $failed->assertSessionHas('success');
        $this->assertSame(RefundStatus::FAILED, $second->fresh()->status);
        $this->assertSame(PaymentStatus::PARTIALLY_REFUNDED, $payment->fresh()->status);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'refund.failed',
            'auditable_id' => $second->id,
        ]);

        // failed -> processed (invalid, terminal state).
        $reopen = $this->patch('/admin/refunds/' . $second->id, ['status' => 'processed']);
        $reopen->assertRedirect();
        $reopen->assertSessionHas('error');
        $this->assertSame(RefundStatus::FAILED, $second->fresh()->status);
        $this->assertDatabaseMissing('audit_logs', [
            'action' => 'refund.processed',
            'auditable_id' => $second->id,
        ]);

        // Same status again -> warning only.
        $same = $this->patch('/admin/refunds/' . $second->id, ['status' => 'failed']);
        $same->assertRedirect();
        $same->assertSessionHas('warning');
        $this->assertSame(RefundStatus::FAILED, $second->fresh()->status);

        // Third refund now allowed again because the failed one no longer reserves funds:
        // remaining = 1,000,000 - 400,000 = 600,000 rials.
        $this->post('/admin/payments/' . $payment->id . '/refunds', [
            'amount_toman' => '60000',
            'reason' => 'استرداد کامل مانده',
            'request_token' => 'state-token-3',
        ])->assertSessionHas('success');

        $third = Refund::query()
            ->where('payment_id', $payment->id)
            ->where('request_token', 'state-token-3')
            ->firstOrFail();

        $this->patch('/admin/refunds/' . $third->id, ['status' => 'processed'])->assertSessionHas('success');
        $this->assertSame(PaymentStatus::REFUNDED, $payment->fresh()->status);
    }

    // ---------------------------------------------------------------------
    // J-03 — reconciliation command
    // ---------------------------------------------------------------------

    public function test_j03_reconcile_command_resolves_unknown_payment_and_records_late_payment_without_reviving_cancelled_appointment(): void
    {
        $patient = $this->makePatient();
        [$branch, $service] = $this->makeBranchAndService();

        // A) pending payment with a still-payable appointment -> paid + confirmed.
        $appointmentA = $this->makeAppointment($patient, $service, $branch, [
            'hold_expires_at' => now()->addHours(2),
        ]);
        $paymentA = $this->makePayment($appointmentA, ['authority' => 'AUTHORITY-J03-PAYABLE']);
        $attemptA = PaymentAttempt::query()->create([
            'payment_id' => $paymentA->id,
            'idempotency_key' => 'j03-key-a',
            'gateway' => 'zarinpal',
            'authority' => 'AUTHORITY-J03-PAYABLE',
            'amount' => 1000000,
            'status' => PaymentAttempt::STATUS_UNKNOWN,
            'expires_at' => now()->addHours(2),
        ]);

        // B) pending payment whose appointment was already cancelled -> late payment, NO revival.
        $appointmentB = $this->makeAppointment($patient, $service, $branch, [
            'status' => AppointmentStatus::CANCELLED,
            'cancelled_at' => now()->subMinutes(45),
            'cancellation_reason' => 'hold_expired',
            'hold_expires_at' => null,
        ]);
        $paymentB = $this->makePayment($appointmentB, ['authority' => 'AUTHORITY-J03-LATE']);

        // Make both payments old enough for the 10-minute default threshold.
        DB::table('payments')->whereIn('id', [$paymentA->id, $paymentB->id])->update(['updated_at' => now()->subMinutes(30)]);
        DB::table('payment_attempts')->where('id', $attemptA->id)->update(['updated_at' => now()->subMinutes(30)]);

        $this->enableLiveGateway();
        Http::fake(function ($request) {
            $authority = $request['authority'] ?? '';

            if ($authority === 'AUTHORITY-J03-PAYABLE') {
                return Http::response($this->verifyFake(1000000, 'REF-J03-A'), 200);
            }

            if ($authority === 'AUTHORITY-J03-LATE') {
                return Http::response($this->verifyFake(1000000, 'REF-J03-B'), 200);
            }

            return Http::response(['data' => []], 400);
        });

        $exitCode = Artisan::call('taban:reconcile-unknown-payments');
        $this->assertSame(0, $exitCode);

        $paymentA->refresh();
        $appointmentA->refresh();
        $paymentB->refresh();
        $appointmentB->refresh();

        // A resolved and confirmed.
        $this->assertSame(PaymentStatus::PAID, $paymentA->status);
        $this->assertSame('REF-J03-A', $paymentA->ref_id);
        $this->assertSame(AppointmentStatus::CONFIRMED, $appointmentA->status);
        $this->assertNull($appointmentA->hold_expires_at);
        $this->assertSame(PaymentAttempt::STATUS_PAID, $attemptA->fresh()->status);
        $this->assertDatabaseHas('audit_logs', ['action' => 'payment.reconciled_paid', 'auditable_id' => $paymentA->id]);
        $this->assertDatabaseHas('appointment_status_histories', [
            'appointment_id' => $appointmentA->id,
            'old_status' => AppointmentStatus::PENDING->value,
            'new_status' => AppointmentStatus::CONFIRMED->value,
        ]);

        // B recorded as paid but appointment stays cancelled (never revived).
        $this->assertSame(PaymentStatus::PAID, $paymentB->status);
        $this->assertSame('REF-J03-B', $paymentB->ref_id);
        $this->assertTrue((bool) ($paymentB->gateway_response['late_payment_after_cancel'] ?? false));
        $this->assertSame(AppointmentStatus::CANCELLED, $appointmentB->status);
        $this->assertSame('hold_expired', $appointmentB->cancellation_reason);
        $this->assertDatabaseHas('audit_logs', ['action' => 'payment.late_after_cancel', 'auditable_id' => $paymentB->id]);
        $this->assertDatabaseMissing('appointment_status_histories', [
            'appointment_id' => $appointmentB->id,
            'new_status' => AppointmentStatus::CONFIRMED->value,
        ]);
    }

    public function test_j03_reconcile_keeps_ambiguous_payment_pending_with_backoff_and_never_cancels_it(): void
    {
        $patient = $this->makePatient();
        [$branch, $service] = $this->makeBranchAndService();
        $appointment = $this->makeAppointment($patient, $service, $branch, [
            'hold_expires_at' => now()->addHours(2),
        ]);
        $payment = $this->makePayment($appointment, ['authority' => 'AUTHORITY-J03-UNKNOWN']);

        DB::table('payments')->where('id', $payment->id)->update(['updated_at' => now()->subMinutes(30)]);

        $this->enableLiveGateway();
        Http::fake([
            '*/pg/v4/payment/verify.json' => Http::response(['errors' => ['message' => 'timeout']], 502),
        ]);

        $this->assertSame(0, Artisan::call('taban:reconcile-unknown-payments'));

        $payment->refresh();
        $appointment->refresh();

        $this->assertSame(PaymentStatus::PENDING, $payment->status);
        $this->assertSame(AppointmentStatus::PENDING, $appointment->status);
        $this->assertDatabaseHas('audit_logs', ['action' => 'payment.reconciled_unknown', 'auditable_id' => $payment->id]);
        Http::assertSentCount(1);

        // updated_at was touched -> an immediate second run does not hammer the gateway.
        $this->assertSame(0, Artisan::call('taban:reconcile-unknown-payments'));
        Http::assertSentCount(1);
    }

    // ---------------------------------------------------------------------
    // Sandbox simulator compatibility
    // ---------------------------------------------------------------------

    public function test_sandbox_simulator_round_trip_still_works_with_payment_attempts(): void
    {
        config(['payment.sandbox' => true]);

        $patient = $this->makePatient();
        [$branch, $service] = $this->makeBranchAndService();
        $appointment = $this->makeAppointment($patient, $service, $branch);
        $payment = $this->makePayment($appointment);

        $start = $this->actingAs($patient, 'patient')->post('/panel/payments/' . $payment->id . '/pay');
        $start->assertRedirect(route('patient.payments.sandbox', ['payment' => $payment->id]));

        $payment->refresh();
        $this->assertStringStartsWith('SBX-', (string) $payment->authority);

        $sandbox = $this->actingAs($patient, 'patient')->get('/panel/payments/sandbox/' . $payment->id);
        $sandbox->assertOk();

        $complete = $this->actingAs($patient, 'patient')->post('/panel/payments/sandbox/' . $payment->id . '/complete', [
            'choice' => 'success',
        ]);

        $complete->assertRedirect(route('patient.payments.callback', [
            'Authority' => $payment->authority,
            'Status' => 'OK',
        ]));

        $callback = $this->actingAs($patient, 'patient')->get($complete->headers->get('Location'));
        $callback->assertOk();
        $callback->assertSee('پرداخت با موفقیت انجام شد');

        $this->assertSame(PaymentStatus::PAID, $payment->fresh()->status);
        $this->assertSame(AppointmentStatus::CONFIRMED, $appointment->fresh()->status);
        $this->assertDatabaseHas('payment_attempts', [
            'payment_id' => $payment->id,
            'authority' => $payment->authority,
            'status' => PaymentAttempt::STATUS_PAID,
        ]);
    }

    // ---------------------------------------------------------------------
    // C-04 — bounded, whitelisted gateway payload storage
    // ---------------------------------------------------------------------

    public function test_c04_stored_gateway_payload_is_bounded_and_whitelisted(): void
    {
        $patient = $this->makePatient();
        [$branch, $service] = $this->makeBranchAndService();
        $appointment = $this->makeAppointment($patient, $service, $branch);
        $payment = $this->makePayment($appointment, ['authority' => 'AUTHORITY-C04']);

        $merchantId = '99999999-8888-7777-6666-555555555555';
        $junk = str_repeat('JUNK_BLOB_<script>alert(1)</script>', 400);
        $hugeMessage = str_repeat('MESSAGE_', 1000);

        $this->enableLiveGateway($merchantId);
        Http::fake([
            '*/pg/v4/payment/verify.json' => Http::response([
                'data' => [
                    'code' => 100,
                    'ref_id' => 'REF-C04',
                    'amount' => 1000000,
                    'card_pan' => '502229******1234',
                    'message' => $hugeMessage,
                    'authority' => 'AUTHORITY-C04',
                    'extra_secret' => $junk,
                    'raw_html' => '<html><body>' . $junk . '</body></html>',
                    'nested' => ['token' => $junk, 'headers' => ['Authorization' => 'Bearer SECRET']],
                ],
                'extra_top_level' => $junk,
                'merchant_id' => $merchantId,
            ], 200),
        ]);

        $response = $this->get('/panel/payments/callback?Authority=AUTHORITY-C04&Status=OK');
        $response->assertOk();

        $payment->refresh();
        $stored = $payment->gateway_response;

        $this->assertIsArray($stored);
        $verify = $stored['verify'] ?? null;

        $this->assertIsArray($verify);
        $this->assertNotEmpty($verify);
        $this->assertSame([], array_diff(array_keys($verify), PaymentGatewayManager::SAFE_RESPONSE_KEYS), 'Only whitelisted keys may be stored.');
        $this->assertSame(100, $verify['code'] ?? null);
        $this->assertSame('REF-C04', $verify['ref_id'] ?? null);
        $this->assertSame(1000000, $verify['amount'] ?? null);
        $this->assertArrayNotHasKey('extra_secret', $verify);
        $this->assertArrayNotHasKey('raw_html', $verify);
        $this->assertArrayNotHasKey('nested', $verify);
        $this->assertArrayNotHasKey('merchant_id', $verify);

        foreach ($verify as $value) {
            if (is_string($value)) {
                $this->assertLessThanOrEqual(240, mb_strlen($value));
            }
        }

        $encoded = (string) json_encode($stored, JSON_UNESCAPED_UNICODE);
        $this->assertStringNotContainsString('JUNK_BLOB', $encoded);
        $this->assertStringNotContainsString('SECRET', $encoded);
        $this->assertStringNotContainsString($merchantId, $encoded);
        $this->assertLessThan(2500, strlen($encoded), 'Stored gateway_response must stay bounded.');
    }
}
