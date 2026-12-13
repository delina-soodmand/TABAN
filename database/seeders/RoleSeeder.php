<?php

namespace Database\Seeders;


use App\Models\Role;
use Illuminate\Database\Seeder;

class RoleSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        Role::query()->firstOrCreate(
            ['name'=>'admin',],
            ['label'=>'مدیر کل'],
        );

        Role::query()->firstOrCreate(
            ['name'=>'receptionist'],
            ['label' => 'پذیرش'],
        );
    }
}
