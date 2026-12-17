<?php

namespace App\Models;

use Database\Factories\PhotoCollectionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * @property int|null $cover_photo_id
 * @property-read int|null $fallback_cover_photo_id
 */
#[Fillable(['category_id', 'title', 'slug', 'description', 'date', 'location', 'is_published', 'position'])]
class PhotoCollection extends Model
{
    /** @use HasFactory<PhotoCollectionFactory> */
    use HasFactory;

    use SoftDeletes;

    /** @return BelongsTo<Category, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /** @param Builder<PhotoCollection> $query */
    #[Scope]
    protected function ordered(Builder $query): void
    {
        $query->orderByDesc('position')->orderByDesc('id');
    }

    /** @param Builder<PhotoCollection> $query */
    #[Scope]
    protected function publishedWithFallbackCover(Builder $query): void
    {
        $query->where('is_published', true)
            ->with('category')
            ->select('photo_collections.*')
            ->addSelect([
                'fallback_cover_photo_id' => Photo::select('id')
                    ->whereColumn('photo_collection_id', 'photo_collections.id')
                    ->orderBy('position')
                    ->orderBy('id')
                    ->limit(1),
            ])
            ->ordered();
    }

    /** @return HasMany<Photo, $this> */
    public function photos(): HasMany
    {
        return $this->hasMany(Photo::class);
    }

    public function markForDeletion(): void
    {
        DB::transaction(function (): void {
            $collection = self::whereKey($this->getKey())->lockForUpdate()->firstOrFail();

            foreach ($collection->photos()->onlyTrashed()->where('upload_incomplete', true)->lockForUpdate()->get() as $photo) {
                if ($photo->uploadMayBeInProgress()) {
                    throw ValidationException::withMessages([
                        'collectionDeletion' => 'Un caricamento potrebbe essere ancora in corso. Attendi prima di eliminare la raccolta.',
                    ]);
                }
            }

            foreach ($collection->photos()->lockForUpdate()->get() as $photo) {
                $photo->markForDeletion(compactCollectionPositions: false);
            }

            $collection->delete();
        });
    }

    public function deleteWithPhotos(): void
    {
        DB::transaction(function (): void {
            $collection = self::onlyTrashed()->whereKey($this->getKey())->lockForUpdate()->firstOrFail();
            if ($collection->photos()->exists()) {
                throw new RuntimeException('La raccolta contiene fotografie non ancora nascoste.');
            }

            foreach ($collection->photos()->onlyTrashed()->lockForUpdate()->get() as $photo) {
                $photo->deleteWithFile();
            }

            $collection->forceDelete();
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'date' => 'date',
            'is_published' => 'boolean',
            'cover_photo_id' => 'integer',
        ];
    }
}
