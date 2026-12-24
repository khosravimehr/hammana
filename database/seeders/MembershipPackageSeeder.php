<?php

namespace Database\Seeders;

use App\Modules\Membership\Models\MembershipPackage;
use Illuminate\Database\Seeder;

/**
 * Starter package, created only when none exists. In production it is seeded INACTIVE:
 * an administrator must review the price in /admin/membership before anything is sold.
 */
class MembershipPackageSeeder extends Seeder
{
    public function run(): void
    {
        if (MembershipPackage::exists()) {
            return;
        }

        MembershipPackage::create([
            'title' => 'بسته عضویت سه‌ماهه',
            'price_rial' => 9_900_000,
            'credits' => 10,
            'validity_days' => 90,
            'credits_expire' => true,
            'is_active' => ! app()->isProduction(),
        ]);
    }
}
