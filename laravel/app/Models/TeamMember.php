<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use App\Models\Concerns\Bilingual;
use App\Models\Concerns\ShowsPhotos;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TeamMember extends Model
{
    use Audited, Bilingual, ShowsPhotos;

    protected const PHOTOS = ['image_id'];

    protected $guarded = [];

    protected $casts = ['is_visible' => 'boolean'];

    public function image(): BelongsTo
    {
        return $this->belongsTo(Image::class);
    }
}
