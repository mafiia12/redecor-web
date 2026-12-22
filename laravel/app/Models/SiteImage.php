<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use App\Models\Concerns\Bilingual;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SiteImage extends Model
{
    use Audited, Bilingual;

    protected $guarded = [];

    protected $casts = ['focal_x' => 'float', 'focal_y' => 'float'];

    public function image(): BelongsTo
    {
        return $this->belongsTo(Image::class);
    }

    public function alt(?string $locale = null): string
    {
        return $this->t('alt', $locale);
    }

    public function position(): string
    {
        return round(100 * ($this->focal_x ?? 0.5)).'% '.round(100 * ($this->focal_y ?? 0.5)).'%';
    }
}
