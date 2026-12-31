<?php

namespace Database\Seeders;

use App\Models\ClinicBranch;
use App\Models\Service;
use App\Models\ServiceCategory;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * OPTIONAL sample data for trying out Phase 2 (online booking + admin new
 * appointment) on a fresh local database. Idempotent (firstOrCreate on
 * services.code, updateOrInsert on working_hours) and safe to re-run.
 *
 * Run with:
 *   php artisan db:seed --class=SampleBookingSeeder --force
 *
 * - 4 sample services (3 online-bookable + 1 that requires a phone call)
 * - working hours for the two real branches (TABAN-DARYA, TABAN-AMIR) matching
 *   the hours published on public/frontend/taban-contact/index.html:
 *     جاده دریا : Saturday–Wednesday 09:00–21:00
 *     امیرمازندرانی : every day 24 hours (00:00–23:59)
 * Prices are in IRR (Rials): 24,000,000 IRR = 2,400,000 Toman.
 */
class SampleBookingSeeder extends Seeder
{
    public function run(): void
    {
        $mri = ServiceCategory::query()->where('slug', 'mri')->first();
        $ct = ServiceCategory::query()->where('slug', 'ct-scan')->first();
        $us = ServiceCategory::query()->where('slug', 'ultrasound')->first();

        $services = [
            [
                'code' => 'MRI-KNEE',
                'name' => 'ام‌آر‌آی زانو',
                'service_category_id' => $mri?->id,
                'description' => 'بدون تزریق · مدت ۳۰ دقیقه · همراه داشتن نسخه پزشک',
                'prep_instructions' => "لطفاً ۱۵ دقیقه زودتر از ساعت نوبت در شعبه حاضر باشید.\nلباس بدون فلز بپوشید؛ جواهرات و ساعت را همراه نداشته باشید.\nاگر سابقه جراحی زانو، پروتز یا پیچ فلزی دارید به تکنسین اطلاع دهید.\nبرای این نوبت نیازی به ناشتا بودن نیست.",
                'duration_minutes' => 30,
                'price' => 24000000,
                'requires_referral' => true,
                'requires_extra_info_form' => true,
                'requires_phone_call' => false,
            ],
            [
                'code' => 'CT-LUNG',
                'name' => 'سی‌تی‌اسکن ریه',
                'service_category_id' => $ct?->id,
                'description' => 'مدت ۲۰ دقیقه · نیاز به بررسی کراتینین',
                'prep_instructions' => "اگر آزمایش کراتینین دارید همراه بیاورید.\nدر صورت بارداری یا احتمال بارداری به پذیرش اطلاع دهید.\nسیگار و دخانیات را حداقل ۲ ساعت قبل مصرف نکنید.",
                'duration_minutes' => 20,
                'price' => 18500000,
                'requires_referral' => true,
                'requires_extra_info_form' => true,
                'requires_phone_call' => false,
            ],
            [
                'code' => 'US-ABD',
                'name' => 'سونوگرافی شکم و لگن',
                'service_category_id' => $us?->id,
                'description' => 'مدت ۲۰ دقیقه · ناشتایی ۶ ساعته لازم است',
                'prep_instructions' => "از ۶ ساعت قبل از نوبت ناشتا باشید (آب بدون گاز آزاد است).\nقبل از مراجعه مثانه را خالی نکنید و مایعات کافی بنوشید.\nداروهای جاری خود را با پزشک هماهنگ کنید.",
                'duration_minutes' => 20,
                'price' => 9000000,
                'requires_referral' => false,
                'requires_extra_info_form' => false,
                'requires_phone_call' => false,
            ],
            [
                'code' => 'MRI-BRAIN-C',
                'name' => 'ام‌آر‌آی مغز با تزریق',
                'service_category_id' => $mri?->id,
                'description' => 'مدت ۴۵ دقیقه · نیازمند تأیید تلفنی پذیرش (کراتینین و سابقه حساسیت)',
                'prep_instructions' => "این خدمت نیازمند تماس پذیرش برای هماهنگی آمادگی و بررسی کراتینین است.\nنتیجه آزمایش کراتینین (حداکثر ۱ هفته اخیر) را همراه بیاورید.\nاگر حساسیت به ماده حاجب یا مشکل کلیوی دارید حتماً اطلاع دهید.",
                'duration_minutes' => 45,
                'price' => 32000000,
                'requires_referral' => true,
                'requires_extra_info_form' => true,
                'requires_phone_call' => true,
            ],
        ];

        foreach ($services as $definition) {
            Service::query()->firstOrCreate(
                ['code' => $definition['code']],
                array_merge($definition, [
                    'online_booking_enabled' => true,
                    'online_discount_percent' => null,
                    'is_active' => true,
                ])
            );
        }

        $darya = ClinicBranch::query()->where('code', 'TABAN-DARYA')->first();
        $amir = ClinicBranch::query()->where('code', 'TABAN-AMIR')->first();

        if ($darya !== null) {
            // Saturday=6, Sunday=0, Monday=1, Tuesday=2, Wednesday=3
            foreach ([6, 0, 1, 2, 3] as $weekday) {
                $this->upsertWorkingHour($darya->id, $weekday, '09:00:00', '21:00:00');
            }
        }

        if ($amir !== null) {
            foreach ([0, 1, 2, 3, 4, 5, 6] as $weekday) {
                $this->upsertWorkingHour($amir->id, $weekday, '00:00:00', '23:59:00');
            }
        }
    }

    private function upsertWorkingHour(int $branchId, int $weekday, string $start, string $end): void
    {
        $now = now();

        $exists = DB::table('working_hours')
            ->whereNull('service_id')
            ->whereNull('device_id')
            ->whereNull('doctor_profile_id')
            ->where('clinic_branch_id', $branchId)
            ->where('weekday', $weekday)
            ->where('starts_at', $start)
            ->where('ends_at', $end)
            ->exists();

        if ($exists) {
            return;
        }

        DB::table('working_hours')->insert([
            'clinic_branch_id' => $branchId,
            'service_id' => null,
            'device_id' => null,
            'doctor_profile_id' => null,
            'weekday' => $weekday,
            'starts_at' => $start,
            'ends_at' => $end,
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }
}
