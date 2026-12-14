<?php

namespace App\Models;

use Database\Factories\ShootingFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int|null $cover_photo_id
 * @property-read int|null $fallback_cover_photo_id
 */
#[Fillable(['title', 'description', 'shooting_date', 'location', 'is_published', 'position'])]
class Shooting extends Model
{
    /** @use HasFactory<ShootingFactory> */
    use HasFactory;

    /** @param Builder<Shooting> $query */
    #[Scope]
    protected function ordered(Builder $query): void
    {
        $query->orderByDesc('position')->orderByDesc('id');
    }

    /** @return HasMany<Photo, $this> */
    public function photos(): HasMany
    {
        return $this->hasMany(Photo::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'shooting_date' => 'date',
            'is_published' => 'boolean',
            'cover_photo_id' => 'integer',
        ];
    }
}
