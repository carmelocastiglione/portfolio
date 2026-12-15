<?php

namespace Database\Seeders;

use App\Models\Category;
use Illuminate\Database\Seeder;

class CategorySeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        Category::firstOrCreate(['name' => 'Shooting'], ['slug' => 'shooting', 'position' => 2]);
        Category::firstOrCreate(['name' => 'Reportage'], ['slug' => 'reportage', 'position' => 1]);
    }
}
