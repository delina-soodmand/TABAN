<?php

namespace Database\Seeders;

use App\Models\ClinicSetting;
use Illuminate\Database\Seeder;

class ClinicSettingSeeder extends Seeder
{
    /**
     * Run the database seeds.
     *
     * Idempotent: firstOrCreate on the unique `key` column; existing values
     * set by the clinic are never overwritten.
     */
    public function run(): void
    {
        $settings = [
            [
                'key' => 'clinic_name',
                'value' => 'مرکز تصویربرداری پزشکی تابان',
                'type' => 'string',
                'is_public' => true,
            ],
            [
                'key' => 'online_booking_discount_percent',
                'value' => '20',
                'type' => 'number',
                'is_public' => true,
            ],
            [
                'key' => 'booking_hold_minutes',
                'value' => '15',
                'type' => 'number',
                'is_public' => false,
            ],
            [
                'key' => 'default_currency',
                'value' => 'IRR',
                'type' => 'string',
                'is_public' => true,
            ],
        ];

        foreach ($settings as $setting) {
            ClinicSetting::query()->firstOrCreate(
                ['key' => $setting['key']],
                [
                    'value' => $setting['value'],
                    'type' => $setting['type'],
                    'is_public' => $setting['is_public'],
                ],
            );
        }
    }
}
