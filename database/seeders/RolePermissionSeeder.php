<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;

class RolePermissionSeeder extends Seeder
{
    /**
     * Attach default permissions to each role.
     *
     * Idempotent: uses syncWithoutDetaching so existing assignments are kept
     * and running this seeder again never duplicates rows.
     */
    public function run(): void
    {
        $rolePermissions = [
            'admin' => ['*'],

            'clinic_manager' => [
                'appointments.view', 'appointments.create', 'appointments.manage', 'appointments.cancel',
                'patients.view', 'patients.manage',
                'imaging_results.view', 'imaging_results.upload', 'imaging_results.publish',
                'forms.manage', 'services.manage', 'doctors.manage',
                'devices.manage', 'devices.maintenance',
                'schedules.manage', 'branches.manage',
                'payments.view', 'payments.record', 'refunds.manage', 'insurances.manage',
                'content.manage', 'staff.manage',
                'notifications.manage', 'integrations.manage',
                'audit_logs.view', 'settings.manage',
            ],

            'receptionist' => [
                'appointments.view', 'appointments.create', 'appointments.manage', 'appointments.cancel',
                'patients.view', 'patients.manage',
                'forms.manage',
                'payments.view', 'payments.record',
            ],

            'technician' => [
                'appointments.view',
                'patients.view',
                'imaging_results.view', 'imaging_results.upload',
                'forms.manage',
                'devices.manage', 'devices.maintenance',
                'schedules.manage',
            ],

            'doctor' => [
                'appointments.view',
                'patients.view',
                'imaging_results.view', 'imaging_results.publish',
            ],

            'accountant' => [
                'appointments.view',
                'patients.view',
                'payments.view', 'payments.record',
                'refunds.manage',
                'insurances.manage',
                'audit_logs.view',
            ],

            'content_editor' => [
                'content.manage',
                'services.manage',
            ],
        ];

        $allPermissionIds = Permission::query()->pluck('id', 'name');

        foreach ($rolePermissions as $roleName => $permissionNames) {
            $role = Role::query()->where('name', $roleName)->first();

            if (! $role) {
                continue;
            }

            $ids = $permissionNames === ['*']
                ? $allPermissionIds->values()->all()
                : $allPermissionIds->only($permissionNames)->values()->all();

            if ($ids === []) {
                continue;
            }

            $role->permissions()->syncWithoutDetaching($ids);
        }
    }
}
