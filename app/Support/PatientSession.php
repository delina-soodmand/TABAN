<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * "Logout other devices" support for the patient guard.
 *
 * Patients have no password (OTP-only login), so Laravel's
 * Auth::logoutOtherDevices($password) cannot be used. Instead every successful
 * OTP login stores the patient's current session epoch (a random token kept in
 * the cache) inside the session. When the patient rotates the epoch, every
 * other session still carrying the old epoch is logged out by the
 * EnsurePatientSessionCurrent middleware on its next request.
 */
class PatientSession
{
    public const SESSION_KEY = 'patient_session_epoch';

    public static function epochKey(int $patientId): string
    {
        return 'patient.session_epoch.' . $patientId;
    }

    public static function currentEpoch(int $patientId): ?string
    {
        $value = Cache::get(self::epochKey($patientId));

        return is_string($value) && $value !== '' ? $value : null;
    }

    public static function rotateEpoch(int $patientId): string
    {
        $epoch = (string) Str::uuid();
        Cache::forever(self::epochKey($patientId), $epoch);

        return $epoch;
    }
}
