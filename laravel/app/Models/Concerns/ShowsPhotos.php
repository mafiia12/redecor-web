<?php

namespace App\Models\Concerns;

use App\Services\PhotoGuard;

/** For models that point at a photo through the columns in PHOTOS. When they stop, the photo may have to leave its address. */
trait ShowsPhotos
{
    public static function bootShowsPhotos(): void
    {
        static::updated(function ($model) {
            $hidden = $model->wasChanged('is_visible') && ! $model->is_visible;
            $left = array_filter(static::PHOTOS, fn ($column) => $hidden || $model->wasChanged($column));
            app(PhotoGuard::class)->release(array_map(fn ($column) => $model->getOriginal($column), $left));
        });
        static::deleted(fn ($model) => app(PhotoGuard::class)->release(array_map(fn ($column) => $model->getAttribute($column), static::PHOTOS)));
    }
}
