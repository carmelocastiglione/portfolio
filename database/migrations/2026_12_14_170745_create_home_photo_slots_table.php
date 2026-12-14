<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('home_photo_slots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('photo_id')->nullable()->unique()->constrained()->nullOnDelete();
            $table->timestamps();
        });

        foreach (range(1, 8) as $slot) {
            DB::table('home_photo_slots')->insert([
                'id' => $slot,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('home_photo_slots');
    }
};
