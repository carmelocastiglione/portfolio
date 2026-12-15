<?php

namespace Database\Factories;

use App\Models\Category;
use App\Models\PhotoCollection;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PhotoCollection>
 */
class PhotoCollectionFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'category_id' => Category::factory(),
            'title' => fake()->sentence(3),
            'slug' => 'collection-'.fake()->unique()->uuid(),
            'description' => fake()->paragraph(),
            'date' => fake()->date(),
            'location' => fake()->city(),
            'is_published' => false,
            'position' => 0,
        ];
    }
}
