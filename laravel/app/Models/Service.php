<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use App\Models\Concerns\Bilingual;
use App\Models\Concerns\ShowsPhotos;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Service extends Model
{
    use Audited, Bilingual, ShowsPhotos;

    protected const PHOTOS = ['image_id', 'hero_image_id'];

    protected $guarded = [];

    protected $casts = ['is_visible' => 'boolean', 'sections' => 'array'];

    public function image(): BelongsTo
    {
        return $this->belongsTo(Image::class);
    }

    public function heroImage(): BelongsTo
    {
        return $this->belongsTo(Image::class, 'hero_image_id');
    }

    public function projects(): BelongsToMany
    {
        return $this->belongsToMany(Project::class);
    }

    public function url(?string $locale = null): string
    {
        return lroute('services.show', ['service' => $this->slug], $locale);
    }
}
