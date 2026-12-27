<?php

namespace Database\Factories;

use App\Models\AdminUser;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Brand>
 */
class BrandFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => fake()->randomElement([
                'ASUS', 'MSI', 'Gigabyte', 'EVGA', 'Corsair',
                'Samsung', 'Western Digital', 'Seagate', 'Kingston', 'G.Skill',
                'Noctua', 'be quiet!', 'Fractal Design', 'NZXT', 'Cooler Master',
            ]),
            'admin_id' => AdminUser::factory(),
        ];
    }
}
