<?php

namespace Database\Factories;

use App\Models\Photo;
use App\Models\Shooting;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Photo>
 */
class PhotoFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'shooting_id' => Shooting::factory(),
            'path' => 'photos/'.fake()->uuid().'.jpg',
            'position' => 0,
        ];
    }
}
