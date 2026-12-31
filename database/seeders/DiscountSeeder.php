<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class DiscountSeeder extends Seeder
{
    /**
     * Run the database seeds.
     *
     * The App\Models\Discount model does not exist yet, so this seeder talks
     * to the `discounts` table directly (created by the
     * 2026_01_02_000003_create_discounts_and_coupons_tables migration).
     *
     * Idempotent: the default 20% online-booking rule is matched on
     * (code = null, applies_to = online_booking, name) and updated in place,
     * so re-running never creates duplicate rules.
     */
    public function run(): void
    {
        $name = 'تخفیف ۲۰ درصدی رزرو آنلاین';
        $now = now();

        $values = [
            'discount_type' => 'percentage',
            'value' => 20,
            'is_active' => true,
            'updated_at' => $now,
        ];

        $existingId = DB::table('discounts')
            ->whereNull('code')
            ->where('applies_to', 'online_booking')
            ->where('name', $name)
            ->value('id');

        if ($existingId !== null) {
            DB::table('discounts')->where('id', $existingId)->update($values);
        } else {
            DB::table('discounts')->updateOrInsert(
                [
                    'code' => null,
                    'applies_to' => 'online_booking',
                    'name' => $name,
                ],
                array_merge($values, ['created_at' => $now]),
            );
        }
    }
}
