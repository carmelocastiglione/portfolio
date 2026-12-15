<?php

namespace Database\Seeders;

use App\Models\PhotoCollection;
use Illuminate\Database\Seeder;

class PhotoCollectionSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        PhotoCollection::factory()->count(3)->create();
    }
}
