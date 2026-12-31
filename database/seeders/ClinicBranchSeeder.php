<?php

namespace Database\Seeders;

use App\Models\ClinicBranch;
use Illuminate\Database\Seeder;

class ClinicBranchSeeder extends Seeder
{
    /**
     * Run the database seeds.
     *
     * Idempotent: updates or creates the two real TABAN branches
     * sourced from public/frontend/taban-contact/index.html.
     */
    public function run(): void
    {
        $branches = [
            [
                'code' => 'TABAN-DARYA',
                'name' => 'مرکز تصویربرداری تابان (جاده دریا)',
                'phone' => '01133032510',
                'address' => 'ساری، کیلومتر ۵ جاده فرح‌آباد، ابتدای فیروزکنده',
                'is_active' => true,
            ],
            [
                'code' => 'TABAN-AMIR',
                'name' => 'کلینیک تصویربرداری تابان (امیرمازندرانی)',
                'phone' => '01133032510',
                'address' => 'ساری، خیابان امیرمازندرانی، ابتدای کوچه یاس، کلینیک تابان',
                'is_active' => true,
            ],
        ];

        foreach ($branches as $branch) {
            ClinicBranch::query()->updateOrCreate(
                ['code' => $branch['code']],
                [
                    'name' => $branch['name'],
                    'phone' => $branch['phone'],
                    'address' => $branch['address'],
                    'is_active' => $branch['is_active'],
                ]
            );
        }

        // Disable the old placeholder row if it was seeded earlier,
        // without deleting it so any existing test appointments stay intact.
        ClinicBranch::query()
            ->where('code', 'TABAN-MAIN')
            ->whereNull('address')
            ->update(['is_active' => false]);
    }
}
