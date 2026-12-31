<?php

use App\Http\Middleware\EnsurePatientSessionCurrent;
use App\Http\Middleware\EnsureStaffPermission;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Phase 0: staff.permission alias (active staff + OR-ed permissions).
        // Phase 2: patient.session alias (logout-other-devices session epoch).
        $middleware->alias([
            'staff.permission' => EnsureStaffPermission::class,
            'patient.session' => EnsurePatientSessionCurrent::class,
        ]);

        // Guests:
        //   /admin*  -> admin login (admin.login)
        //   /panel*  -> patient OTP login (patient.auth.login)
        $middleware->redirectGuestsTo(function (Request $request): string {
            if ($request->is('panel', 'panel/*')) {
                return Route::has('patient.auth.login') ? route('patient.auth.login') : '/panel/login';
            }

            return Route::has('admin.login') ? route('admin.login') : '/admin/login';
        });

        // Already signed-in users who open a guest page (admin/login, panel/login):
        //   /admin*  -> /admin/dashboard  (NOT /admin — public/admin/ is a real folder)
        //   /panel*  -> /panel/dashboard  (NOT /panel — safe against directory shadowing)
        $middleware->redirectUsersTo(function (Request $request): string {
            if ($request->is('panel', 'panel/*')) {
                return Route::has('patient.dashboard') ? route('patient.dashboard') : '/panel/dashboard';
            }

            return Route::has('admin.dashboard') ? route('admin.dashboard') : '/admin/dashboard';
        });
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
