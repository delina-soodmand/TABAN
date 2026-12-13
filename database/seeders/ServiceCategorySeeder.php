<?php

namespace Database\Seeders;

use App\Models\ServiceCategory;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class ServiceCategorySeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $categories = [
            ['slug' => 'mri', 'name' => 'ام‌آر‌آی'],
            ['slug' => 'ct-scan', 'name' => 'سی‌تی‌اسکن'],
            ['slug' => 'ultrasound', 'name' => 'سونوگرافی'],
        ];

        foreach ($categories as $category) {
            ServiceCategory::query()->firstOrCreate(
                ['slug' => $category['slug']],
                ['name' => $category['name']],
            );
        }
    }
}
