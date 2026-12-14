<?php

namespace Database\Factories;

use App\Models\Shooting;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Shooting>
 */
class ShootingFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'title' => fake()->sentence(3),
            'description' => fake()->paragraph(),
            'shooting_date' => fake()->date(),
            'location' => fake()->city(),
            'is_published' => false,
            'position' => 0,
        ];
    }
}
