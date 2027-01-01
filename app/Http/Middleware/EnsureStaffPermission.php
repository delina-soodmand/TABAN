<?php

namespace App\Http\Middleware;

use App\Models\AuditLog;
use App\Models\StaffUser;
use App\Support\StaffSession;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpFoundation\Response;

/**
 * Ensures the request belongs to an active staff user (guard: staff) that has
 * at least one of the required permissions.
 *
 * Usage in routes:
 *   ->middleware('staff.permission:appointments.view')
 *   ->middleware('staff.permission:appointments.view|appointments.manage')
 *   ->middleware('staff.permission:appointments.view,appointments.manage')
 *
 * Multiple permissions are OR-ed. The "admin" role always passes
 * (see StaffUser::hasPermission()). Without any permission argument the
 * middleware only checks that the user is logged in and active.
 *
 * The alias "staff.permission" is registered in bootstrap/app.php.
 *
 * Phase 1 changes (same class, same alias, same behaviour otherwise):
 *   - Browser redirect now points to the admin login route (admin.login).
 *   - A deactivated account is logged out from the staff guard first, so the
 *     guest:staff login page is reachable and cannot loop on /admin.
 */
class EnsureStaffPermission
{
    public function handle(Request $request, Closure $next, string ...$permissions): Response
    {
        $user = Auth::guard('staff')->user();

        if (! $user || ! $user->is_active) {
            // Deactivated accounts keep their old session cookie until it is
            // cleared explicitly; log them out so guest:staff does not bounce
            // them back to the dashboard in a redirect loop.
            if ($user) {
                $this->terminateInactiveStaffSession($request, $user);
            }

            return $this->unauthenticated($request);
        }

        $required = [];

        foreach ($permissions as $permissionGroup) {
            foreach (preg_split('/[|,]/', $permissionGroup) ?: [] as $name) {
                $name = trim($name);

                if ($name !== '') {
                    $required[] = $name;
                }
            }
        }

        $required = array_values(array_unique($required));

        if ($required !== []) {
            $allowed = false;

            foreach ($required as $name) {
                if ($user->hasPermission($name)) {
                    $allowed = true;
                    break;
                }
            }

            if (! $allowed) {
                abort(403, 'شما دسترسی لازم برای این بخش را ندارید.');
            }
        }

        return $next($request);
    }

    /**
     * E-01: guard-scoped logout for a deactivated staff account — removes ONLY the
     * staff guard session (+ staff_* keys) and never wipes a patient session that
     * shares the same browser session; CSRF is rotated only when no patient session
     * exists (exactly like EnsurePatientSessionCurrent).
     */
    private function terminateInactiveStaffSession(Request $request, mixed $user): void
    {
        $staffId = $user instanceof StaffUser ? (int) $user->getKey() : (int) $user->getAuthIdentifier();

        StaffSession::logout($request);

        if ($staffId > 0) {
            AuditLog::query()->create([
                'staff_user_id' => $staffId,
                'patient_id' => null,
                'action' => 'staff.session_terminated_inactive',
                'auditable_type' => StaffUser::class,
                'auditable_id' => $staffId,
                'ip_address' => $request->ip(),
                'user_agent' => mb_substr((string) $request->userAgent(), 0, 500),
                'old_values' => null,
                'new_values' => null,
            ]);
        }
    }

    /**
     * JSON/API requests get a clean 401; browser requests go to the staff
     * login page (admin.login, with /admin/login as a safe fallback).
     */
    protected function unauthenticated(Request $request): Response
    {
        if ($request->expectsJson() || $request->is('api/*')) {
            return response()->json([
                'message' => 'برای دسترسی به این بخش باید با حساب پرسنل وارد شوید.',
            ], 401);
        }

        $loginUrl = Route::has('admin.login') ? route('admin.login') : '/admin/login';

        return redirect()->guest($loginUrl);
    }
}
