<?php

namespace Database\Factories;

use App\Models\Photo;
use App\Models\PhotoCollection;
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
            'photo_collection_id' => PhotoCollection::factory(),
            'path' => 'photos/'.fake()->uuid().'.jpg',
            'position' => 0,
        ];
    }
}
