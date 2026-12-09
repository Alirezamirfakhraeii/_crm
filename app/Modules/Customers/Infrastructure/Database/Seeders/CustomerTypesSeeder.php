<?php

declare(strict_types=1);

namespace App\Modules\Customers\Infrastructure\Database\Seeders;

use App\Modules\Customers\Infrastructure\Persistence\Models\CustomerType;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

final class CustomerTypesSeeder extends Seeder
{
    public function run(): void
    {
        $types = [
            [
                'code' => 'retail_consumer',
                'name' => 'مصرف‌کننده نهایی',
                'sort_order' => 10,
            ],
            [
                'code' => 'retailer',
                'name' => 'فروشگاه',
                'sort_order' => 20,
            ],
            [
                'code' => 'wholesaler',
                'name' => 'عمده‌فروش',
                'sort_order' => 30,
            ],
            [
                'code' => 'distributor',
                'name' => 'توزیع‌کننده',
                'sort_order' => 40,
            ],
            [
                'code' => 'hypermarket',
                'name' => 'هایپرمارکت',
                'sort_order' => 50,
            ],
            [
                'code' => 'corporate',
                'name' => 'مشتری سازمانی',
                'sort_order' => 60,
            ],
            [
                'code' => 'intermediary',
                'name' => 'واسطه',
                'sort_order' => 70,
            ],
            [
                'code' => 'other',
                'name' => 'سایر',
                'sort_order' => 80,
            ],
        ];

        DB::transaction(function () use ($types): void {
            foreach ($types as $type) {
                CustomerType::firstOrCreate(
                    ['code' => $type['code']],
                    [
                        'name' => $type['name'],
                        'sort_order' => $type['sort_order'],
                        'is_active' => true,
                    ],
                );
            }
        });
    }
}
