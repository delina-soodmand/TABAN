<?php

namespace Database\Seeders;

use App\Models\Permission;
use Illuminate\Database\Seeder;

class PermissionSeeder extends Seeder
{
    /**
     * Run the database seeds.
     *
     * Idempotent: safe to run multiple times.
     */
    public function run(): void
    {
        $permissions = [
            // Appointments
            ['name' => 'appointments.view', 'label' => 'مشاهده نوبت‌ها', 'module' => 'appointments'],
            ['name' => 'appointments.create', 'label' => 'ثبت نوبت', 'module' => 'appointments'],
            ['name' => 'appointments.manage', 'label' => 'مدیریت نوبت‌ها', 'module' => 'appointments'],
            ['name' => 'appointments.cancel', 'label' => 'لغو نوبت', 'module' => 'appointments'],

            // Patients
            ['name' => 'patients.view', 'label' => 'مشاهده بیماران', 'module' => 'patients'],
            ['name' => 'patients.manage', 'label' => 'مدیریت بیماران', 'module' => 'patients'],

            // Imaging results
            ['name' => 'imaging_results.view', 'label' => 'مشاهده نتایج تصویربرداری', 'module' => 'imaging_results'],
            ['name' => 'imaging_results.upload', 'label' => 'آپلود نتایج تصویربرداری', 'module' => 'imaging_results'],
            ['name' => 'imaging_results.publish', 'label' => 'انتشار جواب تصویربرداری', 'module' => 'imaging_results'],

            // Forms
            ['name' => 'forms.manage', 'label' => 'مدیریت فرم‌ها', 'module' => 'forms'],

            // Services
            ['name' => 'services.manage', 'label' => 'مدیریت خدمات', 'module' => 'services'],

            // Doctors
            ['name' => 'doctors.manage', 'label' => 'مدیریت پزشکان', 'module' => 'doctors'],

            // Devices
            ['name' => 'devices.manage', 'label' => 'مدیریت تجهیزات', 'module' => 'devices'],
            ['name' => 'devices.maintenance', 'label' => 'نگهداری و تعمیر تجهیزات', 'module' => 'devices'],

            // Schedules & branches
            ['name' => 'schedules.manage', 'label' => 'مدیریت برنامه کاری', 'module' => 'schedules'],
            ['name' => 'branches.manage', 'label' => 'مدیریت شعبه‌ها', 'module' => 'branches'],

            // Payments & refunds
            ['name' => 'payments.view', 'label' => 'مشاهده پرداخت‌ها', 'module' => 'payments'],
            ['name' => 'payments.record', 'label' => 'ثبت پرداخت', 'module' => 'payments'],
            ['name' => 'refunds.manage', 'label' => 'مدیریت بازپرداخت‌ها', 'module' => 'refunds'],

            // Insurances
            ['name' => 'insurances.manage', 'label' => 'مدیریت بیمه‌ها', 'module' => 'insurances'],

            // Content
            ['name' => 'content.manage', 'label' => 'مدیریت محتوا', 'module' => 'content'],

            // Staff & roles
            ['name' => 'staff.manage', 'label' => 'مدیریت کارکنان', 'module' => 'staff'],
            ['name' => 'roles.manage', 'label' => 'مدیریت نقش‌ها و مجوزها', 'module' => 'roles'],

            // Notifications & integrations
            ['name' => 'notifications.manage', 'label' => 'مدیریت اعلان‌ها', 'module' => 'notifications'],
            ['name' => 'integrations.manage', 'label' => 'مدیریت یکپارچه‌سازی‌ها', 'module' => 'integrations'],

            // Audit logs & settings
            ['name' => 'audit_logs.view', 'label' => 'مشاهده لاگ‌های ممیزی', 'module' => 'audit_logs'],
            ['name' => 'settings.manage', 'label' => 'مدیریت تنظیمات کلینیک', 'module' => 'settings'],
        ];

        foreach ($permissions as $permission) {
            // updateOrCreate so existing rows (e.g. the previously misspelled
            // imaging_results.publish label) are corrected on re-run.
            Permission::query()->updateOrCreate(
                ['name' => $permission['name']],
                [
                    'label' => $permission['label'],
                    'module' => $permission['module'],
                ],
            );
        }
    }
}
