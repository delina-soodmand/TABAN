<?php

namespace Database\Seeders;

use App\Models\ClinicBranch;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class ClinicBranchSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        ClinicBranch::query()->FirstOrCreate(
            ['code' => 'TABAN-MAIN'],
            [
                'name' => 'شعبه مرکزی تابان',
                'phone' => null,
                'address' => null,
            ]
        );
    }
}
