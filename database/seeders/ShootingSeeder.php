<?php

namespace Database\Seeders;

use App\Models\Shooting;
use Illuminate\Database\Seeder;

class ShootingSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        Shooting::factory()->count(3)->create();
    }
}
