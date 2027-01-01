<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Guard-scoped staff session cleanup (E-01).
 *
 * The admin panel (guard: staff) and the patient panel (guard: patient) share the
 * same browser session/cookie. Calling session()->invalidate() on staff logout or
 * on kicking out a deactivated staff user would ALSO destroy the patient guard
 * session (and every other session value). Instead we only remove the staff guard
 * key + staff-only session keys and rotate the CSRF token ONLY when no patient
 * session shares this session (same rule as EnsurePatientSessionCurrent).
 */
class StaffSession
{
    /** Prefix reserved for staff-only session data (forgotten on staff logout). */
    public const KEY_PREFIX = 'staff_';

    /**
     * Logs out the staff guard only, leaving any patient session intact.
     */
    public static function logout(?Request $request = null): void
    {
        $request ??= app()->bound('request') ? request() : null;

        $guard = Auth::guard('staff');
        $guardKey = $guard->getName();

        // Removes the staff guard key (+ remember-me cookie) from the session.
        $guard->logout();

        if ($request !== null && $request->hasSession()) {
            $session = $request->session();

            $keysToForget = [$guardKey];

            // Drop any staff-specific session keys (e.g. staff_*) that might be
            // added later, while keeping _token and patient/session keys.
            foreach (array_keys($session->all()) as $key) {
                if (is_string($key) && str_starts_with($key, self::KEY_PREFIX)) {
                    $keysToForget[] = $key;
                }
            }

            $session->forget(array_values(array_unique($keysToForget)));

            // Rotate the CSRF token ONLY when no patient session shares this session.
            if (! Auth::guard('patient')->check()) {
                $session->regenerateToken();
            }
        }
    }
}
