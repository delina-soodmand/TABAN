<?php

namespace App\Http\Middleware;

use App\Support\PatientSession;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Enforces the patient session epoch ("logout other devices").
 *
 * Alias: patient.session (registered in bootstrap/app.php).
 * When the patient rotates the epoch from the profile page, every other
 * session keeps the old epoch and is logged out here on its next request.
 */
class EnsurePatientSessionCurrent
{
    public function handle(Request $request, Closure $next): Response
    {
        $patient = Auth::guard('patient')->user();

        if ($patient !== null) {
            $patientId = (int) $patient->getAuthIdentifier();
            $currentEpoch = PatientSession::currentEpoch($patientId);

            if ($currentEpoch !== null && $request->session()->get(PatientSession::SESSION_KEY) !== $currentEpoch) {
                Auth::guard('patient')->logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                if ($request->expectsJson()) {
                    return response()->json(['message' => 'نشست شما منقضی شده است؛ لطفاً دوباره وارد شوید.'], 401);
                }

                return redirect()->route('patient.auth.login')
                    ->with('error', 'نشست شما در دستگاه دیگری به‌روز شده است؛ لطفاً دوباره وارد شوید.');
            }
        }

        return $next($request);
    }
}
