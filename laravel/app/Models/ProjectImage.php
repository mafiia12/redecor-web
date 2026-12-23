<?php

namespace App\Models;

use App\Models\Concerns\Bilingual;
use App\Models\Concerns\ShowsPhotos;
use App\Services\PhotoGuard;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Arr;

class ProjectImage extends Model
{
    use Bilingual, ShowsPhotos;

    protected const PHOTOS = ['image_id'];

    public const KINDS = ['render', 'executed'];

    protected $guarded = [];

    protected $casts = ['is_cover' => 'boolean', 'focal_x' => 'float', 'focal_y' => 'float', 'quality_override_at' => 'datetime'];

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function image(): BelongsTo
    {
        return $this->belongsTo(Image::class);
    }

    public function alt(?string $locale = null): string
    {
        return $this->t('alt', $locale) ?: ($this->t('caption', $locale) ?: $this->project->t('title', $locale));
    }

    public function position(): string
    {
        return round(100 * ($this->focal_x ?? 0.5)).'% '.round(100 * ($this->focal_y ?? 0.5)).'%';
    }

    protected static function booted(): void
    {
        static::saving(function (ProjectImage $p) {
            throw_unless(in_array($p->kind, self::KINDS, true), \InvalidArgumentException::class, 'Every photo is either a render or executed work.');
        });
        static::saved(function (ProjectImage $p) {
            if ($p->is_cover) {
                static::where('project_id', $p->project_id)->whereKeyNot($p->id)->where('is_cover', true)->update(['is_cover' => false]);
            }
        });
        static::updated(fn (ProjectImage $p) => AuditLog::record('update', $p, Arr::except($p->getChanges(), ['updated_at', 'sort_order'])));
        static::deleted(function (ProjectImage $p) {
            AuditLog::record('delete', $p, ['project_id' => $p->project_id]);
            if (! Project::publiclyVisible()->whereKey($p->project_id)->exists()) {
                app(PhotoGuard::class)->dropFromPlaces([$p->image_id]);
            }
        });
    }
}
