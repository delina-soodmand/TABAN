<?php

namespace App\Http\Controllers\Admin\Auth;

use App\Http\Controllers\Admin\Concerns\InteractsWithAdminPanel;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\StaffUser;
use App\Support\PersianDigits;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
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
            $this->recordStaffEvent($request, $staff, 'staff.login_blocked_inactive');

            throw ValidationException::withMessages([
                'login' => 'حساب پرسنلی شما غیرفعال شده است. با مدیر کل کلینیک تماس بگیرید.',
            ]);
        }

        $remember = (bool) ($validated['remember'] ?? false);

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

        Auth::guard('staff')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()
            ->route('admin.login')
            ->with('success', 'با موفقیت از پنل مدیران خارج شدید.');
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
