<?php

namespace Database\Seeders;

use App\Models\AdminUser;
use App\Models\BlueprintProductAttrGroup;
use App\Models\ProductType;
use Illuminate\Database\Seeder;

class ProductTypeSeeder extends Seeder
{
    public function run(): void
    {
        $now = now();
        $admin_id = AdminUser::whereUsername('admin')->first()->id;

        $rows = [
            ['name' => 'CPU',               'admin_id' => $admin_id, 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'Mainboard',         'admin_id' => $admin_id, 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'Graphic Card',      'admin_id' => $admin_id, 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'Memory',            'admin_id' => $admin_id, 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'Harddisk',          'admin_id' => $admin_id, 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'Solid State Drive', 'admin_id' => $admin_id, 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'M.2',               'admin_id' => $admin_id, 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'Power Supply',      'admin_id' => $admin_id, 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'Case',              'admin_id' => $admin_id, 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'CPU Cooler',        'admin_id' => $admin_id, 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'CPU Liquid Cooler', 'admin_id' => $admin_id, 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'Monitor',           'admin_id' => $admin_id, 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'Keyboard',          'admin_id' => $admin_id, 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'Mouse',             'admin_id' => $admin_id, 'created_at' => $now, 'updated_at' => $now],
        ];


        foreach ($rows as $row) {
            $productType = ProductType::firstOrCreate(['name' => $row['name']], $row);
            BlueprintProductAttrGroup::firstOrCreate(['product_type_id' => $productType->id]);
        }
    }
}
