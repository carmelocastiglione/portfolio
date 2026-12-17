<?php

namespace App\Models;

use Database\Factories\PhotoFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

#[Fillable(['photo_collection_id', 'path', 'position'])]
class Photo extends Model
{
    /** @use HasFactory<PhotoFactory> */
    use HasFactory;

    use SoftDeletes;

    /** @return BelongsTo<PhotoCollection, $this> */
    public function photoCollection(): BelongsTo
    {
        return $this->belongsTo(PhotoCollection::class);
    }

    public static function thumbnailPath(string $path): string
    {
        return substr($path, 0, -4).'-thumb.jpg';
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'upload_incomplete' => 'boolean',
            'upload_failed' => 'boolean',
        ];
    }

    public function uploadMayBeInProgress(): bool
    {
        return $this->upload_incomplete
            && ! $this->upload_failed
            && $this->created_at->isAfter(now()->subMinutes(10));
    }

    public function markForDeletion(bool $compactCollectionPositions = true): void
    {
        DB::transaction(function () use ($compactCollectionPositions): void {
            $collection = PhotoCollection::whereKey($this->photo_collection_id)->lockForUpdate()->firstOrFail();
            $photo = self::whereKey($this->getKey())->lockForUpdate()->firstOrFail();

            DB::table('home_photo_slots')->where('photo_id', $photo->id)->update(['photo_id' => null, 'updated_at' => now()]);
            if ($collection->cover_photo_id === $photo->id) {
                $collection->cover_photo_id = null;
                $collection->save();
            }

            $disk = config('filesystems.photos_disk');
            if (! is_string($disk) || $disk === '') {
                throw new RuntimeException('Il disco delle fotografie non è configurato.');
            }

            $photo->deletion_disk = $disk;
            $photo->save();
            $photo->delete();

            if ($compactCollectionPositions) {
                $remainingPhotos = $collection->photos()
                    ->orderBy('position')
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get();

                foreach ($remainingPhotos as $index => $remainingPhoto) {
                    $remainingPhoto->update(['position' => $index + 1]);
                }
            }
        });
    }

    public function deleteWithFile(): void
    {
        DB::transaction(function (): void {
            $photo = self::onlyTrashed()->whereKey($this->getKey())->lockForUpdate()->firstOrFail();
            if (! is_string($photo->deletion_disk) || $photo->deletion_disk === '') {
                throw new RuntimeException('Il disco della fotografia da eliminare non è disponibile.');
            }

            $disk = Storage::disk($photo->deletion_disk);

            foreach ([$photo->path, self::thumbnailPath($photo->path)] as $path) {
                if (! $disk->delete($path)) {
                    throw new RuntimeException("Impossibile eliminare il file {$path} dal disco {$photo->deletion_disk}.");
                }
            }

            $photo->forceDelete();
        });
    }
}
