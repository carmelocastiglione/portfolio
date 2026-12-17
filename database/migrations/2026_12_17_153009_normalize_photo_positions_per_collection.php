<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $collectionIds = DB::table('photos')
            ->whereNull('deleted_at')
            ->distinct()
            ->orderBy('photo_collection_id')
            ->pluck('photo_collection_id');

        foreach ($collectionIds as $collectionId) {
            $photoIds = DB::table('photos')
                ->where('photo_collection_id', $collectionId)
                ->whereNull('deleted_at')
                ->orderBy('position')
                ->orderBy('id')
                ->pluck('id');

            foreach ($photoIds as $index => $photoId) {
                DB::table('photos')->where('id', $photoId)->update(['position' => $index + 1]);
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // The normalization preserves the current order, so its original numeric labels are not needed.
    }
};
