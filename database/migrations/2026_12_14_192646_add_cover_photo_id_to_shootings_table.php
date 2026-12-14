<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('shootings', function (Blueprint $table) {
            $table->foreignId('cover_photo_id')->nullable()->constrained('photos')->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('shootings', function (Blueprint $table) {
            $table->dropConstrainedForeignId('cover_photo_id');
        });
    }
};
