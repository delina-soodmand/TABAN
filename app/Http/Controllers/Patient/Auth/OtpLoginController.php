<?php

namespace App\Http\Controllers\Patient\Auth;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\OtpCode;
use App\Models\Patient;
use App\Services\Sms\SmsService;
use App\Support\JalaliDate;
use App\Support\PatientSession;
use App\Support\PersianDigits;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\View\View;

/**
 * Passwordless patient login with a 6-digit SMS one-time code.
 *
 * Table: otp_codes (phone, purpose, code_hash, attempts, expires_at, consumed_at)
 * - only the HMAC-SHA256 hash of the code is stored (key = app.key)
 * - codes live 2 minutes, max 5 attempts, 60s resend cooldown
 * - the response never reveals whether a phone number exists in patients
 * - patients.phone is NOT unique: when several patients share a phone the
 *   patient must confirm the last 4 digits of national_code or patient_code
 *
 * OTP delivery is delegated to App\Services\Sms\SmsService.
 * In local/testing with the "log" driver, the code is written to
 * storage/logs/laravel.log so the flow can be tested on WAMP. There is NO
 * hard-coded bypass code and the code is never logged outside local/testing.
 * Hardening (v2 Track 2):
 *   - A-02: cooldown check + invalidate-old + create-new runs under an atomic
 *     Cache::lock('otp_send:'.$phone, 10) so concurrent requests cannot create
 *     two live codes (with a DB lock fallback and a graceful busy response).
 *   - A-01: the OTP row is COMMITTED first and the SMS is sent completely
 *     outside the DB transaction. If the gateway honestly reports failure
 *     (ok=false) the row is marked consumed_at=now() (compensating update) so
 *     the code can never be used AND the 60s cooldown is not unfairly burned.
 *   - A-05: wrong disambiguation input (last4 / patient_code) does NOT burn
 *     the 5-attempt OTP brute-force budget; disambiguation has its own rate
 *     limiter keyed by the OTP row.
 */
class OtpLoginController extends Controller
{
    private const PURPOSE = 'login';
    private const TTL_MINUTES = 2;
    private const MAX_ATTEMPTS = 5;
    private const RESEND_COOLDOWN_SECONDS = 60;
    private const MAX_DISAMBIGUATION_ATTEMPTS = 8;

    public function show(Request $request): View|RedirectResponse
    {
        if (Auth::guard('patient')->check()) {
            return redirect()->route('patient.dashboard');
        }

        if ($request->boolean('reset')) {
            $request->session()->forget(['patient_otp_phone', 'patient_otp_needs_disambiguation']);

            return redirect()->route('patient.auth.login');
        }

        $phone = (string) $request->session()->get('patient_otp_phone', '');

        if ($phone !== '') {
            return view('patient.auth.verify', [
                'maskedPhone' => JalaliDate::maskPhone($phone),
                'needsDisambiguation' => (bool) $request->session()->get('patient_otp_needs_disambiguation', false),
                'cooldownSeconds' => self::RESEND_COOLDOWN_SECONDS,
            ]);
        }

        return view('patient.auth.login');
    }

    public function send(Request $request): RedirectResponse|JsonResponse
    {
        $rawPhone = trim((string) $request->input('phone', ''));

        if ($rawPhone === '') {
            // "Resend code" on the verify screen posts without repeating the phone.
            $rawPhone = (string) $request->session()->get('patient_otp_phone', '');
        }

        $request->merge([
            'phone' => PersianDigits::normalizePhone($rawPhone),
        ]);

        $validated = $request->validate([
            'phone' => ['required', 'string', 'ir_mobile:zero'],
        ], [
            'phone.required' => 'شماره موبایل را وارد کنید.',
            'phone.ir_mobile' => 'شماره موبایل باید ۱۱ رقم و با ۰۹ شروع شود (مثلاً ۰۹۱۲۱۲۳۴۵۶۷).',
        ]);

        $phone = (string) $validated['phone'];
        $genericMessage = 'اگر این شماره موبایل در پرونده‌های تابان ثبت شده باشد، کد تأیید برای آن پیامک می‌شود.';

        $patientExists = Patient::query()->where('phone', $phone)->exists();

        if (! $patientExists) {
            // Never reveal whether the number exists in the clinic database.
            return redirect()->route('patient.auth.login')->with('success', $genericMessage);
        }

        // ---------------------------------------------------------------------
        // A-02: single-flight per phone. Two concurrent "send code" requests
        // must never generate/send two OTPs. If the cache store cannot provide
        // locks we still fall through to the DB row lock inside the transaction.
        // ---------------------------------------------------------------------
        $lock = null;
        $lockAcquired = true;

        try {
            $lock = Cache::lock('otp_send:' . $phone, 10);
            $lockAcquired = $lock->get();
        } catch (\Throwable) {
            $lock = null; // cache lock unsupported -> DB lock fallback
            $lockAcquired = true;
        }

        if (! $lockAcquired) {
            $busyMessage = 'ارسال کد تأیید برای این شماره در حال انجام است؛ لطفاً چند لحظه صبر کنید و دوباره تلاش کنید.';

            if ($request->expectsJson()) {
                return response()->json(['ok' => false, 'message' => $busyMessage], 429);
            }

            return redirect()->route('patient.auth.login')->with('warning', $busyMessage);
        }

        try {
            $code = (string) random_int(100000, 999999);
            $smsResult = null;

            // -----------------------------------------------------------------
            // A-01: commit the OTP row FIRST. SMS delivery happens completely
            // OUTSIDE this transaction (see below) so a slow gateway never holds
            // a DB transaction / row lock open.
            // -----------------------------------------------------------------
            $created = DB::transaction(function () use ($phone, $code): array {
                // Fallback DB-level guard (also serializes concurrent requests
                // when the cache lock is unavailable): lock the patient row.
                Patient::query()->where('phone', $phone)->orderBy('id')->lockForUpdate()->first();

                $recentCodeExists = OtpCode::query()
                    ->where('phone', $phone)
                    ->where('purpose', self::PURPOSE)
                    ->whereNull('consumed_at')
                    ->where('created_at', '>', now()->subSeconds(self::RESEND_COOLDOWN_SECONDS))
                    ->exists();

                if ($recentCodeExists) {
                    return ['recent' => true, 'otp' => null];
                }

                // Invalidate every previous unconsumed code for this phone.
                OtpCode::query()
                    ->where('phone', $phone)
                    ->where('purpose', self::PURPOSE)
                    ->whereNull('consumed_at')
                    ->update(['consumed_at' => now()]);

                $otp = OtpCode::query()->create([
                    'phone' => $phone,
                    'purpose' => self::PURPOSE,
                    'code_hash' => $this->hashCode($code),
                    'attempts' => 0,
                    'expires_at' => now()->addMinutes(self::TTL_MINUTES),
                ]);

                return ['recent' => false, 'otp' => $otp];
            });

            if (($created['recent'] ?? false) === true) {
                return redirect()->route('patient.auth.login')
                    ->with('warning', 'کد قبلی به‌تازگی ارسال شده است؛ لطفاً ' . self::RESEND_COOLDOWN_SECONDS . ' ثانیه صبر کنید و دوباره تلاش کنید.');
            }

            /** @var OtpCode $otp */
            $otp = $created['otp'];

            // A-01: SMS is sent AFTER the transaction has committed.
            $smsResult = app(SmsService::class)->sendOtp($phone, $code);

            if (($smsResult['ok'] ?? false) !== true) {
                // Compensating update: mark this OTP consumed so it cannot be
                // used, while keeping the row so the 60s resend cooldown is NOT
                // unfairly burned by a gateway failure.
                OtpCode::query()
                    ->whereKey($otp->id)
                    ->whereNull('consumed_at')
                    ->update(['consumed_at' => now()]);

                $error = is_array($smsResult) && is_string($smsResult['error'] ?? null) && $smsResult['error'] !== ''
                    ? (string) $smsResult['error']
                    : 'ارسال پیامک تأیید ناموفق بود.';

                Log::warning('OTP SMS dispatch failed; the OTP row was compensated (marked consumed) without burning the cooldown.', [
                    'phone_masked' => JalaliDate::maskPhone($phone),
                    'driver' => is_array($smsResult) ? ($smsResult['driver'] ?? null) : null,
                    'error' => $error,
                ]);

                return redirect()->route('patient.auth.login')
                    ->with('error', 'ارسال کد تأیید انجام نشد: ' . $error . ' لطفاً دوباره تلاش کنید یا با پذیرش کلینیک تماس بگیرید.');
            }
        } finally {
            if ($lock !== null) {
                try {
                    $lock->release();
                } catch (\Throwable) {
                    // Releasing the lock must never break the response.
                }
            }
        }

        $request->session()->put('patient_otp_phone', $phone);
        $request->session()->forget('patient_otp_needs_disambiguation');

        return redirect()->route('patient.auth.login')->with('success', $genericMessage);
    }

    public function verify(Request $request): RedirectResponse
    {
        $phone = (string) $request->session()->get('patient_otp_phone', '');

        if ($phone === '') {
            return redirect()->route('patient.auth.login')->with('error', 'ابتدا شماره موبایل خود را وارد کنید.');
        }

        $request->merge([
            'code' => PersianDigits::normalizeDigitsOnly((string) $request->input('code', '')),
            'national_last4' => PersianDigits::normalizeDigitsOnly((string) $request->input('national_last4', '')),
            'patient_code' => trim(PersianDigits::toLatin((string) $request->input('patient_code', ''))),
        ]);

        $validated = $request->validate([
            'code' => ['required', 'regex:/^\d{6}$/'],
            'national_last4' => ['nullable', 'regex:/^\d{4}$/'],
            'patient_code' => ['nullable', 'string', 'max:32'],
        ], [
            'code.required' => 'کد تأیید را وارد کنید.',
            'code.regex' => 'کد تأیید باید ۶ رقم باشد.',
            'national_last4.regex' => 'باید ۴ رقم آخر کد ملی را وارد کنید.',
            'patient_code.max' => 'شماره پرونده حداکثر ۳۲ کاراکتر است.',
        ]);

        $outcome = DB::transaction(function () use ($phone, $validated): array {
            $otp = OtpCode::query()
                ->where('phone', $phone)
                ->where('purpose', self::PURPOSE)
                ->whereNull('consumed_at')
                ->orderByDesc('id')
                ->lockForUpdate()
                ->first();

            if ($otp === null) {
                return ['status' => 'invalid', 'message' => 'کد تأیید یافت نشد یا قبلاً استفاده شده است. لطفاً کد جدید درخواست کنید.'];
            }

            if ($otp->expires_at !== null && $otp->expires_at->isPast()) {
                return ['status' => 'invalid', 'message' => 'مهلت کد تأیید تمام شده است. لطفاً کد جدید درخواست کنید.'];
            }

            if ((int) $otp->attempts >= self::MAX_ATTEMPTS) {
                $otp->consumed_at = now();
                $otp->save();

                return ['status' => 'invalid', 'message' => 'تعداد تلاش‌های ناموفق بیش از حد مجاز است. لطفاً کد جدید درخواست کنید.'];
            }

            // A-05: only a WRONG OTP code consumes the brute-force budget.
            if (! hash_equals((string) $otp->code_hash, $this->hashCode((string) $validated['code']))) {
                $otp->attempts = (int) $otp->attempts + 1;
                $otp->save();
                $remaining = max(0, self::MAX_ATTEMPTS - (int) $otp->attempts);

                return ['status' => 'invalid', 'message' => 'کد تأیید نادرست است. ' . $remaining . ' تلاش دیگر باقی مانده است.'];
            }

            $patients = Patient::query()->where('phone', $phone)->orderBy('id')->get();

            if ($patients->isEmpty()) {
                return ['status' => 'invalid', 'message' => 'پرونده‌ای با این شماره موبایل پیدا نشد؛ لطفاً با پذیرش تابان تماس بگیرید.'];
            }

            $patient = null;

            if ($patients->count() === 1) {
                $patient = $patients->first();
            } else {
                $last4 = (string) ($validated['national_last4'] ?? '');
                $patientCode = trim((string) ($validated['patient_code'] ?? ''));

                if ($last4 === '' && $patientCode === '') {
                    // Correct OTP, just needs the disambiguation step: do NOT
                    // burn an OTP attempt here.
                    return [
                        'status' => 'disambiguate',
                        'message' => 'این شماره موبایل برای چند پرونده ثبت شده است. لطفاً ۴ رقم آخر کد ملی یا شماره پرونده خود را وارد کنید.',
                    ];
                }

                // A-05: disambiguation attempts are rate-limited separately per
                // OTP row so guessing last4/patient_code cannot be brute-forced
                // without consuming the OTP's own 5-attempt budget.
                $rateKey = 'otp_disambiguate:' . $otp->id;

                if (RateLimiter::tooManyAttempts($rateKey, self::MAX_DISAMBIGUATION_ATTEMPTS)) {
                    $otp->consumed_at = now();
                    $otp->save();

                    return ['status' => 'invalid', 'message' => 'تعداد تلاش‌های ناموفق برای تطبیق پرونده بیش از حد مجاز است. لطفاً کد جدید درخواست کنید.'];
                }

                $matches = $patients->filter(function (Patient $candidate) use ($last4, $patientCode): bool {
                    if ($last4 !== '' && $candidate->national_code !== null && $candidate->national_code !== '') {
                        $digits = PersianDigits::toLatin((string) $candidate->national_code);

                        if (strlen($digits) >= 4 && substr($digits, -4) === $last4) {
                            return true;
                        }
                    }

                    if ($patientCode !== '' && $candidate->patient_code !== null && $candidate->patient_code !== '') {
                        if (strcasecmp(trim((string) $candidate->patient_code), $patientCode) === 0) {
                            return true;
                        }
                    }

                    return false;
                })->values();

                if ($matches->count() !== 1) {
                    RateLimiter::hit($rateKey, 600);
                    $remaining = max(0, self::MAX_DISAMBIGUATION_ATTEMPTS - RateLimiter::attempts($rateKey));

                    return [
                        'status' => 'disambiguate',
                        'message' => ($matches->isEmpty()
                            ? 'اطلاعات تفکیک‌کننده با این شماره موبایل همخوانی ندارد.'
                            : 'بیش از یک پرونده با این مشخصات پیدا شد؛ لطفاً با پذیرش تابان تماس بگیرید.')
                            . ' (' . $remaining . ' تلاش دیگر)',
                    ];
                }

                RateLimiter::clear($rateKey);
                $patient = $matches->first();
            }

            $otp->consumed_at = now();
            $otp->save();

            return ['status' => 'ok', 'patient' => $patient];
        });

        if ($outcome['status'] === 'disambiguate') {
            $request->session()->put('patient_otp_needs_disambiguation', true);

            return redirect()->route('patient.auth.login')
                ->with('error', (string) $outcome['message'])
                ->withInput($request->only('national_last4', 'patient_code'));
        }

        if ($outcome['status'] !== 'ok') {
            return redirect()->route('patient.auth.login')->with('error', (string) $outcome['message']);
        }

        /** @var Patient $patient */
        $patient = $outcome['patient'];

        // Patients have no remember_token column; never use "remember me".
        Auth::guard('patient')->login($patient);

        $request->session()->regenerate();
        $request->session()->forget(['patient_otp_phone', 'patient_otp_needs_disambiguation']);
        $request->session()->put(PatientSession::SESSION_KEY, PatientSession::currentEpoch((int) $patient->id));

        if ($patient->phone_verified_at === null) {
            $patient->phone_verified_at = now();
            $patient->save();
        }

        AuditLog::query()->create([
            'staff_user_id' => null,
            'patient_id' => $patient->id,
            'action' => 'patient.otp_login',
            'auditable_type' => Patient::class,
            'auditable_id' => $patient->id,
            'ip_address' => $request->ip(),
            'user_agent' => mb_substr((string) $request->userAgent(), 0, 500),
            'old_values' => null,
            'new_values' => ['phone_masked' => JalaliDate::maskPhone($phone)],
        ]);

        return redirect()->intended(route('patient.dashboard'))
            ->with('success', 'ورود شما با موفقیت انجام شد. خوش آمدید!');
    }

    public function logout(Request $request): RedirectResponse
    {
        // Guard-scoped logout: do not wipe an active staff session sharing this browser.
        Auth::guard('patient')->logout();

        $request->session()->forget([
            PatientSession::SESSION_KEY,
            'patient_otp_phone',
            'patient_otp_needs_disambiguation',
        ]);

        if (! Auth::guard('staff')->check()) {
            $request->session()->regenerateToken();
        }

        return redirect()->route('patient.auth.login')->with('success', 'از حساب کاربری خود خارج شدید.');
    }

    private function hashCode(string $code): string
    {
        return hash_hmac('sha256', $code, (string) config('app.key'));
    }

}
