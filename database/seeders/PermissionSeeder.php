<?php

namespace Database\Seeders;

use App\Models\Permission;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class PermissionSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        Permission::query()->firstOrCreate(
            ['name' => 'appointments.create'],
            ['label' =>  'ثبت نوبت', 'module' => 'appointments'],
        );

        Permission::query()->firstOrCreate(
            ['name' => 'imaging_results.publish'],
            ['label' => 'انتشار جوواب تصویر برداری', 'module' => 'imaging_results'],
        );
    }
}
