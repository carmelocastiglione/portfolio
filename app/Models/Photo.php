<?php

namespace App\Models;

use Database\Factories\PhotoFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

#[Fillable(['photo_collection_id', 'path', 'position'])]
class Photo extends Model
{
    /** @use HasFactory<PhotoFactory> */
    use HasFactory;

    /** @return BelongsTo<PhotoCollection, $this> */
    public function photoCollection(): BelongsTo
    {
        return $this->belongsTo(PhotoCollection::class);
    }

    public static function thumbnailPath(string $path): string
    {
        return substr($path, 0, -4).'-thumb.jpg';
    }

    public function deleteWithFile(): void
    {
        if (! Storage::disk(config('filesystems.photos_disk'))->delete([$this->path, self::thumbnailPath($this->path)])) {
            throw new RuntimeException('Impossibile eliminare il file della fotografia.');
        }

        $this->delete();
    }
}
