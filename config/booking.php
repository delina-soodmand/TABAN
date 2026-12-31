<?php

/*
|--------------------------------------------------------------------------
| TABAN online booking engine configuration (Phase 2)
|--------------------------------------------------------------------------
| hold_minutes: fallback if clinic_settings.booking_hold_minutes is missing
|               (ClinicSettingSeeder already seeds 15 minutes).
| slot_step_minutes: distance between two offered slot start times.
| horizon_days: how many days ahead the patient booking wizard shows.
| use_default_hours_when_missing: if no working_hours row exists for a
|   weekday/branch/service, slot generation falls back to default_hours.
|   Set to false in production once the clinic's real working hours are
|   configured in the admin panel.
*/

return [

    'hold_minutes' => (int) env('BOOKING_HOLD_MINUTES', 15),

    'slot_step_minutes' => (int) env('BOOKING_SLOT_STEP_MINUTES', 30),

    'horizon_days' => (int) env('BOOKING_HORIZON_DAYS', 7),

    'online_discount_percent_default' => 20,

    'use_default_hours_when_missing' => filter_var(env('BOOKING_DEFAULT_HOURS_FALLBACK', true), FILTER_VALIDATE_BOOL),

    'default_hours' => [
        'starts_at' => env('BOOKING_DEFAULT_START', '09:00'),
        'ends_at' => env('BOOKING_DEFAULT_END', '18:00'),
    ],

];
