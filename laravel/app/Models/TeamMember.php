<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use App\Models\Concerns\Bilingual;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TeamMember extends Model
{
    use Audited, Bilingual;

    protected $guarded = [];

    protected $casts = ['is_visible' => 'boolean'];

    public function image(): BelongsTo
    {
        return $this->belongsTo(Image::class);
    }
}
