<?php

namespace Database\Seeders;

use App\Models\ProductType;
use Illuminate\Database\Seeder;

class ProductTypeSeeder extends Seeder
{
    public function run(): void
    {
        $now = now();

        $rows = [
            ['id' => 1,  'name' => 'CPU',               'admin_id' => 1, 'created_at' => $now, 'updated_at' => $now],
            ['id' => 2,  'name' => 'Mainboard',         'admin_id' => 1, 'created_at' => $now, 'updated_at' => $now],
            ['id' => 3,  'name' => 'Graphic Card',      'admin_id' => 1, 'created_at' => $now, 'updated_at' => $now],
            ['id' => 4,  'name' => 'Memory',            'admin_id' => 1, 'created_at' => $now, 'updated_at' => $now],
            ['id' => 5,  'name' => 'Harddisk',          'admin_id' => 1, 'created_at' => $now, 'updated_at' => $now],
            ['id' => 6,  'name' => 'Solid State Drive', 'admin_id' => 1, 'created_at' => $now, 'updated_at' => $now],
            ['id' => 7,  'name' => 'M.2',               'admin_id' => 1, 'created_at' => $now, 'updated_at' => $now],
            ['id' => 8,  'name' => 'Power Supply',      'admin_id' => 1, 'created_at' => $now, 'updated_at' => $now],
            ['id' => 9,  'name' => 'Case',              'admin_id' => 1, 'created_at' => $now, 'updated_at' => $now],
            ['id' => 10, 'name' => 'CPU Cooler',        'admin_id' => 1, 'created_at' => $now, 'updated_at' => $now],
            ['id' => 11, 'name' => 'CPU Liquid Cooler', 'admin_id' => 1, 'created_at' => $now, 'updated_at' => $now],
            ['id' => 12, 'name' => 'Monitor',           'admin_id' => 1, 'created_at' => $now, 'updated_at' => $now],
            ['id' => 13, 'name' => 'Keyboard',          'admin_id' => 1, 'created_at' => $now, 'updated_at' => $now],
            ['id' => 14, 'name' => 'Mouse',             'admin_id' => 1, 'created_at' => $now, 'updated_at' => $now],
        ];

        ProductType::upsert(
            $rows,
            ['id'],
            ['name', 'admin_id', 'updated_at']
        );
    }
}
