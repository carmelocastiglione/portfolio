<?php

use App\Models\Photo;
use App\Models\PhotoCollection;

test('existing photo positions are normalized per collection without counting deleted photos', function () {
    $collection = PhotoCollection::factory()->create();
    $deletedPhoto = Photo::factory()->for($collection)->create(['position' => 1]);
    $deletedPhoto->delete();
    $first = Photo::factory()->for($collection)->create(['position' => 4]);
    $second = Photo::factory()->for($collection)->create(['position' => 12]);
    $otherCollection = PhotoCollection::factory()->create();
    $otherPhoto = Photo::factory()->for($otherCollection)->create(['position' => 50]);

    $migration = require database_path('migrations/2026_12_17_153009_normalize_photo_positions_per_collection.php');
    $migration->up();

    expect($collection->photos()->orderBy('position')->pluck('id')->all())->toBe([$first->id, $second->id]);
    expect($collection->photos()->orderBy('position')->pluck('position')->all())->toBe([1, 2]);
    expect($otherPhoto->fresh()->position)->toBe(1);
    expect($deletedPhoto->fresh()->position)->toBe(1);
});
