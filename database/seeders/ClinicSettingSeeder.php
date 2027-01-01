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
        $smsScenarios = [
            [
                'key' => 'appointment_confirmed',
                'title' => 'تأیید نوبت',
                'trigger' => 'appointment.confirmed',
                'enabled' => true,
            ],
            [
                'key' => 'otp_login',
                'title' => 'رمز یک‌بارمصرف ورود (OTP)',
                'trigger' => 'patient.auth.otp',
                'enabled' => true,
            ],
            [
                'key' => 'appointment_reminder_24h',
                'title' => 'یادآوری ۲۴ ساعت قبل از نوبت',
                'trigger' => 'appointment.reminder_24h',
                'enabled' => true,
            ],
            [
                'key' => 'result_ready',
                'title' => 'آماده شدن جواب (مرحله ۱ تصاویر / مرحله ۲ گزارش)',
                'trigger' => 'medical_record.images_ready + medical_record.report_ready',
                'enabled' => true,
            ],
        ];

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
            // ---- Real clinic rules (handwritten answer sheet) ----
            [
                'key' => 'show_service_prices_to_patients',
                'value' => '0',
                'type' => 'boolean',
                'is_public' => true,
            ],
            [
                'key' => 'payment_mode',
                'value' => 'deposit_only',
                'type' => 'string',
                'is_public' => true,
            ],
            [
                'key' => 'allow_patient_cancellation',
                'value' => '0',
                'type' => 'boolean',
                'is_public' => true,
            ],
            [
                'key' => 'record_download_expiry_days',
                'value' => '7',
                'type' => 'number',
                'is_public' => true,
            ],
            [
                'key' => 'his_vendor',
                'value' => 'Mehr (HIS / PACS / RIS)',
                'type' => 'string',
                'is_public' => false,
            ],
            [
                'key' => 'emergency_slots_per_day',
                'value' => '2',
                'type' => 'number',
                'is_public' => false,
            ],
            [
                'key' => 'sms_scenarios',
                'value' => json_encode($smsScenarios, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '[]',
                'type' => 'json',
                'is_public' => false,
            ],
            [
                'key' => 'free_support_months',
                'value' => '3',
                'type' => 'number',
                'is_public' => false,
            ],
            [
                'key' => 'clinic_phone',
                'value' => '01133032510',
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
