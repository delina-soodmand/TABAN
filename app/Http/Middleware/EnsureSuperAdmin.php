<?php

namespace App\Http\Middleware;

use App\Support\StaffSession;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpFoundation\Response;

/**
 * Super Admin only gate (guard: staff).
 *
 * Passes only when the signed-in staff user:
 *   - exists on the "staff" guard,
 *   - is_active === true, and
 *   - holds the "admin" role (the Super Admin role from RoleSeeder).
 *
 * Otherwise:
 *   - guests / deactivated accounts are logged out and sent to admin.login
 *     (JSON/API requests get 401),
 *   - active non-admin staff get 403 with a clear Persian message.
 *
 * Used directly on the routes in routes/admin.php:
 *   ->middleware(\App\Http\Middleware\EnsureSuperAdmin::class)
 * so bootstrap/app.php does NOT need to be touched (no alias change).
 */
class EnsureSuperAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::guard('staff')->user();

        if (! $user || ! $user->is_active) {
            if ($user) {
                // E-01: guard-scoped logout — keep any patient session sharing the
                // same browser session alive (never session()->invalidate()).
                StaffSession::logout($request);
            }

            return $this->unauthenticated($request);
        }

        if (! method_exists($user, 'hasRole') || ! $user->hasRole('admin')) {
            abort(403, 'این بخش فقط برای مدیر کل (Super Admin) در دسترس است.');
        }

        return $next($request);
    }

    /**
     * JSON/API requests get a clean 401; browser requests go to the staff
     * login page (admin.login, with /admin/login as a safe fallback).
     */
    protected function unauthenticated(Request $request): Response
    {
        if ($request->expectsJson() || $request->is('api/*')) {
            return response()->json([
                'message' => 'برای دسترسی به این بخش باید با حساب مدیر کل وارد شوید.',
            ], 401);
        }

        $loginUrl = Route::has('admin.login') ? route('admin.login') : '/admin/login';

        return redirect()->guest($loginUrl);
    }
}
