<?php

namespace App\Support;

use App\Models\Appointment;
use Illuminate\Support\Str;

/**
 * Generates unique human-readable booking codes such as TB-1405-K7M2Q.
 * The appointments.booking_code column is unique and 32 characters long.
 */
class BookingCode
{
    public static function generate(): string
    {
        $year = function_exists('verta') ? verta()->format('Y') : now()->format('Y');
        $attempts = 0;

        do {
            $code = 'TB-' . $year . '-' . strtoupper(Str::random(5));
            $exists = Appointment::query()->where('booking_code', $code)->exists();
            $attempts++;
        } while ($exists && $attempts < 20);

        return $code;
    }
}
