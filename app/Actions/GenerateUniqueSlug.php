<?php

namespace App\Actions;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

class GenerateUniqueSlug
{
    /** @param Builder<*> $query */
    public function __invoke(string $value, Builder $query): string
    {
        $base = rtrim(substr(Str::slug($value), 0, 240), '-');

        if ($base === '') {
            return '';
        }

        $slug = $base;
        $suffix = 2;

        while ((clone $query)->where('slug', $slug)->exists()) {
            $slug = $base.'-'.$suffix++;
        }

        return $slug;
    }
}
