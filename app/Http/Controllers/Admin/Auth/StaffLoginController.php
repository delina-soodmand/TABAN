<?php

namespace App\Http\Controllers\Admin\Auth;

use App\Http\Controllers\Admin\Concerns\InteractsWithAdminPanel;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\StaffUser;
use App\Support\JalaliDate;
use App\Support\PersianDigits;
use App\Support\StaffSession;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Login / logout for the clinic staff (guard: staff, table: staff_users).
 *
 * The login field accepts EITHER the staff phone number OR the staff email.
 * Staff accounts must have is_active = true.
 */
class StaffLoginController extends Controller
{
    use InteractsWithAdminPanel;

    /** Maximum failed login attempts per identifier + IP inside the decay window. */
    private const MAX_LOGIN_ATTEMPTS = 5;

    /** Decay window for the composite login limiter (seconds). */
    private const LOGIN_DECAY_SECONDS = 60;

    public function showLoginForm(): View|RedirectResponse
    {
        if (auth('staff')->check() && auth('staff')->user()?->is_active) {
            return redirect()->route('admin.dashboard');
        }

        return view('admin.auth.login');
    }

    public function login(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'login' => ['required', 'string', 'max:190'],
            'password' => ['required', 'string', 'max:190'],
            'remember' => ['nullable', 'boolean'],
        ], [
            'login.required' => 'شماره موبایل یا ایمیل را وارد کنید.',
            'password.required' => 'رمز عبور را وارد کنید.',
        ]);

        $login = trim((string) $validated['login']);
        $password = (string) $validated['password'];
        $isEmail = filter_var($login, FILTER_VALIDATE_EMAIL) !== false;

        $lookup = $isEmail
            ? strtolower($login)
            : PersianDigits::normalizePhone($login);

        // Composite brute-force key: canonical identifier (lower-case email /
        // normalised phone) + client IP, so Persian/Latin digit variants share one bucket.
        $throttleKey = $this->throttleKey($lookup, (string) $request->ip());

        if (RateLimiter::tooManyAttempts($throttleKey, self::MAX_LOGIN_ATTEMPTS)) {
            $seconds = max(1, RateLimiter::availableIn($throttleKey));

            $this->recordLoginThrottled($request, $login, $isEmail, $seconds);

            throw ValidationException::withMessages([
                'login' => 'تلاش‌های ناموفق برای ورود بیش از حد مجاز است؛ لطفاً پس از '
                    . PersianDigits::toPersian((string) $seconds)
                    . ' ثانیه دوباره تلاش کنید.',
            ]);
        }

        $staff = StaffUser::query()
            ->where(function ($query) use ($isEmail, $lookup): void {
                if ($isEmail) {
                    $query->whereRaw('LOWER(email) = ?', [$lookup]);
                } else {
                    $query->where('phone', $lookup);
                }
            })
            ->first();

        if (! $staff || ! Hash::check($password, $staff->password)) {
            RateLimiter::hit($throttleKey, self::LOGIN_DECAY_SECONDS);

            if ($staff) {
                $this->recordStaffEvent($request, $staff, 'staff.login_failed', [
                    'phone' => $staff->phone,
                ]);
            }

            throw ValidationException::withMessages([
                'login' => 'شماره موبایل/ایمیل یا رمز عبور درست نیست.',
            ]);
        }

        if (! $staff->is_active) {
            RateLimiter::hit($throttleKey, self::LOGIN_DECAY_SECONDS);

            $this->recordStaffEvent($request, $staff, 'staff.login_blocked_inactive');

            throw ValidationException::withMessages([
                'login' => 'حساب پرسنلی شما غیرفعال شده است. با مدیر کل کلینیک تماس بگیرید.',
            ]);
        }

        $remember = (bool) ($validated['remember'] ?? false);

        // A successful login wipes the failed-attempt counter for this identifier + IP.
        RateLimiter::clear($throttleKey);

        // Guard-scoped login + session fixation protection. session()->regenerate()
        // rotates the session id and CSRF token but KEEPS all session data, so a
        // patient guard session in the same browser stays logged in (E-01).
        Auth::guard('staff')->login($staff, $remember);
        $request->session()->regenerate();

        $staff->forceFill(['last_login_at' => now()])->save();

        $this->recordStaffEvent($request, $staff, 'staff.login', [
            'last_login_at' => $staff->last_login_at?->toDateTimeString(),
            'remember' => $remember,
        ]);

        return redirect()->intended(route('admin.dashboard'));
    }

    public function logout(Request $request): RedirectResponse
    {
        $staff = auth('staff')->user();

        if ($staff instanceof StaffUser) {
            $this->recordStaffEvent($request, $staff, 'staff.logout');
        }

        // Guard-scoped cleanup (E-01): never call session()->invalidate() here —
        // the admin panel and the patient panel share one session, and a patient
        // signed in on the same browser must stay logged in. CSRF is rotated only
        // when no patient session shares this session.
        StaffSession::logout($request);

        return redirect()
            ->route('admin.login')
            ->with('success', 'با موفقیت از پنل مدیران خارج شدید.');
    }

    /**
     * Composite limiter key: lower-cased identifier + client IP.
     */
    private function throttleKey(string $identifier, string $ip): string
    {
        return mb_strtolower(trim($identifier)) . '|' . $ip;
    }

    /**
     * Writes one audit_logs row when an identifier + IP is temporarily locked out.
     * The submitted password is NEVER written to the audit log.
     */
    private function recordLoginThrottled(Request $request, string $login, bool $isEmail, int $seconds): void
    {
        $maskedIdentifier = $isEmail
            ? $this->maskEmail($login)
            : JalaliDate::maskPhone(PersianDigits::normalizePhone($login));

        AuditLog::query()->create([
            'staff_user_id' => null,
            'patient_id' => null,
            'action' => 'auth.admin_login_throttled',
            'auditable_type' => StaffUser::class,
            'auditable_id' => null,
            'ip_address' => $request->ip(),
            'user_agent' => mb_substr((string) $request->userAgent(), 0, 500),
            'old_values' => null,
            'new_values' => [
                'identifier_masked' => $maskedIdentifier,
                'max_attempts' => self::MAX_LOGIN_ATTEMPTS,
                'remaining_seconds' => $seconds,
            ],
        ]);
    }

    private function maskEmail(string $email): string
    {
        $parts = explode('@', strtolower(trim($email)), 2);
        $local = $parts[0] ?? '';
        $domain = $parts[1] ?? '';

        if ($local === '') {
            return '***';
        }

        $visible = mb_substr($local, 0, 1);

        return $visible . '***' . ($domain !== '' ? '@' . $domain : '');
    }

    /**
     * audit_logs row for a login / logout event.
     * Here the staff user IS the actor, so staff_user_id is the staff id.
     *
     * @param  array<string, mixed>  $newValues
     */
    private function recordStaffEvent(
        Request $request,
        StaffUser $staff,
        string $action,
        array $newValues = [],
    ): void {
        AuditLog::query()->create([
            'staff_user_id' => (int) $staff->getKey(),
            'patient_id' => null,
            'action' => $action,
            'auditable_type' => StaffUser::class,
            'auditable_id' => (int) $staff->getKey(),
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'old_values' => null,
            'new_values' => $newValues === [] ? null : $newValues,
        ]);
    }
}
