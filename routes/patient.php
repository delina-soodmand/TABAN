<?php

use App\Http\Controllers\Patient\AppointmentBookingController;
use App\Http\Controllers\Patient\AppointmentController;
use App\Http\Controllers\Patient\Auth\OtpLoginController;
use App\Http\Controllers\Patient\DashboardController;
use App\Http\Controllers\Patient\MedicalRecordController;
use App\Http\Controllers\Patient\PatientInsuranceController;
use App\Http\Controllers\Patient\PaymentCallbackController;
use App\Http\Controllers\Patient\PaymentController;
use App\Http\Controllers\Patient\ProfileController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| TABAN Patient Panel Routes (Phase 2 — FULL patient.php)
|--------------------------------------------------------------------------
| Loaded from routes/web.php with a single line:
|
|   require __DIR__.'/patient.php';
|
| Because it is required from inside routes/web.php, every route below gets
| the "web" middleware group (session, cookies, CSRF protection).
|
| URL prefix: /panel   (NOT /panel root for the dashboard: the dashboard is
| /panel/dashboard, mirroring /admin/dashboard so a real directory under
| public/ can never shadow the route on PHP's built-in server.)
|
| Route names: patient.*   (guards: auth:patient / guest:patient)
| The "patient.session" middleware alias (EnsurePatientSessionCurrent) is
| registered in bootstrap/app.php.
|
| Sandbox routes (patient.payments.sandbox / patient.payments.sandbox.complete)
| exist ONLY when config('payment.sandbox') is true AND APP_ENV is
| local/testing — never in production.
*/

Route::prefix('panel')->name('patient.')->group(function (): void {
    // /panel -> /panel/dashboard (the dashboard itself requires auth:patient)
    Route::redirect('/', '/panel/dashboard')->name('home');

    // ---------- Payment gateway callback (J-01: session-independent) ----------
    // Banks redirect the browser here with only Authority/Status; the patient
    // session may have expired (or the redirect can land in another browser /
    // in-app webview). The payment is looked up strictly by `authority` in the
    // DB and verified with the gateway server-side, so this route MUST stay
    // OUTSIDE auth:patient + patient.session. Rate-limited against probing.
    Route::get('payments/callback', [PaymentCallbackController::class, 'handle'])
        ->middleware('throttle:30,1')
        ->name('payments.callback');

    // ---------- Guests (OTP login) ----------
    Route::middleware('guest:patient')->group(function (): void {
        Route::get('login', [OtpLoginController::class, 'show'])
            ->name('auth.login');

        Route::post('login/otp', [OtpLoginController::class, 'send'])
            ->middleware('throttle:5,1')
            ->name('auth.otp.send');

        Route::post('login/verify', [OtpLoginController::class, 'verify'])
            ->middleware('throttle:10,1')
            ->name('auth.otp.verify');
    });

    // ---------- Authenticated patient ----------
    Route::middleware(['auth:patient', 'patient.session'])->group(function (): void {
        Route::post('logout', [OtpLoginController::class, 'logout'])
            ->name('logout');

        Route::get('dashboard', [DashboardController::class, 'index'])
            ->name('dashboard');

        // ---------- Appointments ----------
        Route::get('appointments', [AppointmentController::class, 'index'])
            ->name('appointments.index');

        Route::get('appointments/create', [AppointmentBookingController::class, 'create'])
            ->name('appointments.create');

        Route::post('appointments/hold', [AppointmentBookingController::class, 'hold'])
            ->middleware('throttle:20,1')
            ->name('appointments.hold');

        Route::post('appointments', [AppointmentBookingController::class, 'store'])
            ->middleware('throttle:20,1')
            ->name('appointments.store');

        Route::delete('appointments/{appointment}', [AppointmentController::class, 'cancel'])
            ->whereNumber('appointment')
            ->name('appointments.cancel');

        // ---------- Medical records (signed URLs, private disk) ----------
        Route::get('records', [MedicalRecordController::class, 'index'])
            ->name('records.index');

        Route::get('records/{record}/files/{file}/download', [MedicalRecordController::class, 'download'])
            ->whereNumber('record')
            ->whereNumber('file')
            ->middleware('signed')
            ->name('records.download');

        // ---------- Payments ----------
        Route::get('payments', [PaymentController::class, 'index'])
            ->name('payments.index');

        // POST-only (CSRF-protected form): starting/continuing a gateway payment
        // must never be triggerable by a GET link, prefetch or crawler.
        Route::post('payments/{payment}/pay', [PaymentController::class, 'pay'])
            ->whereNumber('payment')
            ->name('payments.pay');

        // Local/testing gateway simulator — never registered in production.
        if (config('payment.sandbox') && app()->environment(['local', 'testing'])) {
            Route::get('payments/sandbox/{payment}', [PaymentCallbackController::class, 'sandbox'])
                ->whereNumber('payment')
                ->name('payments.sandbox');

            Route::post('payments/sandbox/{payment}/complete', [PaymentCallbackController::class, 'sandboxComplete'])
                ->whereNumber('payment')
                ->name('payments.sandbox.complete');
        }

        // ---------- Profile & insurances ----------
        Route::get('profile', [ProfileController::class, 'index'])
            ->name('profile.index');

        Route::put('profile', [ProfileController::class, 'update'])
            ->name('profile.update');

        Route::post('profile/insurances', [PatientInsuranceController::class, 'store'])
            ->name('insurances.store');

        Route::delete('profile/insurances/{insurance}', [PatientInsuranceController::class, 'destroy'])
            ->whereNumber('insurance')
            ->name('insurances.destroy');

        Route::delete('sessions', [ProfileController::class, 'destroyOtherSessions'])
            ->name('sessions.destroy');
    });
});
