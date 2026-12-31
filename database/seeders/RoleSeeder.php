<?php

namespace Database\Seeders;

use App\Models\Role;
use Illuminate\Database\Seeder;

class RoleSeeder extends Seeder
{
    /**
     * Run the database seeds.
     *
     * Idempotent: safe to run multiple times.
     */
    public function run(): void
    {
        $roles = [
            ['name' => 'admin', 'label' => 'مدیر کل', 'description' => 'دسترسی کامل به تمام بخش‌های سامانه'],
            ['name' => 'clinic_manager', 'label' => 'مدیر اجرایی کلینیک', 'description' => 'مدیریت عملیات روزانه کلینیک'],
            ['name' => 'receptionist', 'label' => 'پذیرش', 'description' => 'ثبت و مدیریت نوبت‌ها و بیماران'],
            ['name' => 'technician', 'label' => 'تکنسین تصویربرداری', 'description' => 'انجام و آپلود نتایج تصویربرداری و نگهداری تجهیزات'],
            ['name' => 'doctor', 'label' => 'پزشک / رادیولوژیست', 'description' => 'مشاهده و انتشار گزارش‌های تصویربرداری'],
            ['name' => 'accountant', 'label' => 'مالی و بیمه', 'description' => 'مدیریت پرداخت‌ها، بازپرداخت‌ها و بیمه‌ها'],
            ['name' => 'content_editor', 'label' => 'ادمین محتوا', 'description' => 'مدیریت محتوای سایت، مقالات و خدمات'],
        ];

        foreach ($roles as $role) {
            Role::query()->firstOrCreate(
                ['name' => $role['name']],
                [
                    'label' => $role['label'],
                    'description' => $role['description'],
                ],
            );
        }
    }
}
