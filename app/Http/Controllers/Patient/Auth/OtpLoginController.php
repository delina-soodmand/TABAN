<?php

namespace App\Http\Controllers\Patient\Auth;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\OtpCode;
use App\Models\Patient;
use App\Support\JalaliDate;
use App\Support\PatientSession;
use App\Support\PersianDigits;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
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
 * In local/testing, when no SMS gateway is configured, the code is written to
 * storage/logs/laravel.log so the flow can be tested on WAMP. There is NO
 * hard-coded bypass code and the code is never logged outside local/testing.
 */
class OtpLoginController extends Controller
{
    private const PURPOSE = 'login';
    private const TTL_MINUTES = 2;
    private const MAX_ATTEMPTS = 5;
    private const RESEND_COOLDOWN_SECONDS = 60;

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

    public function send(Request $request): RedirectResponse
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

        $recentCodeExists = OtpCode::query()
            ->where('phone', $phone)
            ->where('purpose', self::PURPOSE)
            ->whereNull('consumed_at')
            ->where('created_at', '>', now()->subSeconds(self::RESEND_COOLDOWN_SECONDS))
            ->exists();

        if ($recentCodeExists) {
            return redirect()->route('patient.auth.login')
                ->with('warning', 'کد قبلی بهتازگی ارسال شده است؛ لطفاً ' . self::RESEND_COOLDOWN_SECONDS . ' ثانیه صبر کنید و دوباره تلاش کنید.');
        }

        $code = (string) random_int(100000, 999999);

        DB::transaction(function () use ($phone, $code): void {
            // Invalidate every previous unconsumed code for this phone.
            OtpCode::query()
                ->where('phone', $phone)
                ->where('purpose', self::PURPOSE)
                ->whereNull('consumed_at')
                ->update(['consumed_at' => now()]);

            OtpCode::query()->create([
                'phone' => $phone,
                'purpose' => self::PURPOSE,
                'code_hash' => $this->hashCode($code),
                'attempts' => 0,
                'expires_at' => now()->addMinutes(self::TTL_MINUTES),
            ]);
        });

        $this->deliverCode($phone, $code);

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

            $otp->attempts = (int) $otp->attempts + 1;

            if (! hash_equals((string) $otp->code_hash, $this->hashCode((string) $validated['code']))) {
                $otp->save();
                $remaining = max(0, self::MAX_ATTEMPTS - (int) $otp->attempts);

                return ['status' => 'invalid', 'message' => 'کد تأیید نادرست است. ' . $remaining . ' تلاش دیگر باقی مانده است.'];
            }

            $patients = Patient::query()->where('phone', $phone)->orderBy('id')->get();

            if ($patients->isEmpty()) {
                $otp->save();

                return ['status' => 'invalid', 'message' => 'پرونده‌ای با این شماره موبایل پیدا نشد؛ لطفاً با پذیرش تابان تماس بگیرید.'];
            }

            $patient = null;

            if ($patients->count() === 1) {
                $patient = $patients->first();
            } else {
                $last4 = (string) ($validated['national_last4'] ?? '');
                $patientCode = trim((string) ($validated['patient_code'] ?? ''));

                if ($last4 === '' && $patientCode === '') {
                    $otp->save();

                    return [
                        'status' => 'disambiguate',
                        'message' => 'این شماره موبایل برای چند پرونده ثبت شده است. لطفاً ۴ رقم آخر کد ملی یا شماره پرونده خود را وارد کنید.',
                    ];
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
                    $otp->save();

                    return [
                        'status' => 'disambiguate',
                        'message' => $matches->isEmpty()
                            ? 'اطلاعات تفکیک‌کننده با این شماره موبایل همخوانی ندارد.'
                            : 'بیش از یک پرونده با این مشخصات پیدا شد؛ لطفاً با پذیرش تابان تماس بگیرید.',
                    ];
                }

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
        Auth::guard('patient')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('patient.auth.login')->with('success', 'از حساب کاربری خود خارج شدید.');
    }

    private function hashCode(string $code): string
    {
        return hash_hmac('sha256', $code, (string) config('app.key'));
    }

    /**
     * SMS delivery.
     *
     * No SMS provider is wired in this phase. In local/testing (never in
     * production) the generated code is logged so the OTP flow can be tested.
     * In production with no configured gateway the code stays hashed and the
     * attempt is logged WITHOUT the code.
     */
    private function deliverCode(string $phone, string $code): void
    {
        $driver = config('services.sms.driver');
        $gatewayConfigured = is_string($driver) && $driver !== '' && $driver !== 'log';

        if ($gatewayConfigured) {
            // Integration point: send $code to $phone through the configured SMS provider.
            Log::info('OTP SMS dispatch requested', ['phone_masked' => JalaliDate::maskPhone($phone)]);

            return;
        }

        if (app()->environment(['local', 'testing'])) {
            Log::info('[TABAN][LOCAL OTP] کد ورود پنل بیمار (فقط محیط local/testing)', [
                'phone' => $phone,
                'code' => $code,
                'expires_in_minutes' => self::TTL_MINUTES,
            ]);

            return;
        }

        Log::warning('SMS gateway is not configured; OTP code was not delivered.', [
            'phone_masked' => JalaliDate::maskPhone($phone),
        ]);
    }
}
