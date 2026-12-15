<?php

namespace Database\Seeders;

use App\Models\Photo;
use App\Models\PhotoCollection;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class PhotoSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $photoCollection = PhotoCollection::factory()->create();
        $image = imagecreatetruecolor(640, 480);
        $stream = fopen('php://temp', 'w+b');

        if ($image === false || $stream === false || ! imagejpeg($image, $stream, 85)) {
            throw new RuntimeException('Impossibile creare la fotografia di esempio.');
        }

        rewind($stream);
        $photo = Photo::factory()->for($photoCollection)->make(['position' => 1]);
        $stored = Storage::disk(config('filesystems.photos_disk'))->put($photo->path, $stream, 'private');
        fclose($stream);

        if (! $stored) {
            throw new RuntimeException('Impossibile salvare la fotografia di esempio.');
        }

        $photo->save();
    }
}
