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
        Schema::table('photos', function (Blueprint $table) {
            $table->boolean('upload_incomplete')->default(false);
            $table->boolean('upload_failed')->default(false);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (DB::table('photos')->where('upload_incomplete', true)->exists()) {
            throw new RuntimeException('Completa la pulizia dei caricamenti incompleti prima di annullare la migrazione.');
        }

        Schema::table('photos', function (Blueprint $table) {
            $table->dropColumn(['upload_incomplete', 'upload_failed']);
        });
    }
};
