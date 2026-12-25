<?php

namespace App\Models\Concerns;

use Illuminate\Support\Str;

/** Fills an empty slug from the name when a record is first saved. */
trait HasSlug
{
    public static function bootHasSlug(): void
    {
        static::saving(function (self $model): void {
            if (filled($model->slug)) {
                return;
            }

            $base = Str::slug((string) ($model->getAttribute('name') ?? $model->getAttribute('title'))) ?: Str::lower(Str::random(8));
            $slug = $base;

            for ($n = 2; static::query()->where('slug', $slug)->whereKeyNot($model->getKey() ?? 0)->exists(); $n++) {
                $slug = "{$base}-{$n}";
            }

            $model->slug = $slug;
        });
    }
}
