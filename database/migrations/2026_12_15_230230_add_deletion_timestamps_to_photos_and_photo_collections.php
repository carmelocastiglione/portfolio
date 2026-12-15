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
            $table->softDeletes();
            $table->string('deletion_disk')->nullable();
        });

        Schema::table('photo_collections', function (Blueprint $table) {
            $table->softDeletes();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (DB::table('photos')->whereNotNull('deleted_at')->exists()
            || DB::table('photo_collections')->whereNotNull('deleted_at')->exists()) {
            throw new RuntimeException('Completa le eliminazioni in sospeso prima di annullare la migrazione.');
        }

        Schema::table('photos', function (Blueprint $table) {
            $table->dropSoftDeletes();
            $table->dropColumn('deletion_disk');
        });

        Schema::table('photo_collections', function (Blueprint $table) {
            $table->dropSoftDeletes();
        });
    }
};
