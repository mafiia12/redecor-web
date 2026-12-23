<?php

namespace App\Models;

use App\Models\Concerns\Approvable;
use App\Models\Concerns\Audited;
use App\Models\Concerns\Bilingual;
use App\Support\Visibility;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

class Project extends Model
{
    use Approvable, Audited, Bilingual;

    public const APPROVAL_SUBJECT = 'project';

    public const REQUIRED_APPROVAL = 'client_permission_to_publish';

    public const PERMISSION_COLUMN = 'publish_permission';

    protected $guarded = [];

    protected $casts = [
        'highlights' => 'array',
        'featured' => 'boolean',
        'published' => 'boolean',
        'is_test' => 'boolean',
        'year' => 'integer',
        'area_m2' => 'float',
    ];

    public function categories(): BelongsToMany
    {
        return $this->belongsToMany(Category::class)->orderBy('sort_order');
    }

    public function services(): BelongsToMany
    {
        return $this->belongsToMany(Service::class)->orderBy('sort_order');
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    protected function photoIds(): array
    {
        return $this->photos()->pluck('image_id')->all();
    }

    public function publishBlocker(): ?string
    {
        return $this->photos()->exists() ? null : __('admin.needs_photos');
    }

    public function photos(): HasMany
    {
        return $this->hasMany(ProjectImage::class)->orderBy('sort_order')->orderBy('id');
    }

    /** What the current visitor may see: approved projects, or every real one while previewing. */
    public function scopeVisible(Builder $q): Builder
    {
        if (Visibility::previewing()) {
            return $q->where('is_test', false)->where('title_en', 'not like', '%[%')->has('photos');
        }

        return $q->publiclyVisible();
    }

    public function scopePubliclyVisible(Builder $q): Builder
    {
        $q->where('published', true)->where('is_test', false)->where('title_en', 'not like', '%[%')->has('photos');

        return config('redecor.enforce_approvals') ? $q->where('publish_permission', 'approved') : $q;
    }

    public function scopeOrdered(Builder $q): Builder
    {
        return $q->orderBy('sort_order')->orderBy('id');
    }

    /** For lists of projects: loads each project's cover and leaves its other photos in the database. */
    public function scopeWithCover(Builder $q): Builder
    {
        return $q->with(['photos' => fn ($photos) => $photos->with('image')->where(fn ($w) => $w->where('is_cover', true)
            ->orWhereNotExists(fn ($other) => $other->from('project_images as other')->whereColumn('other.project_id', 'project_images.project_id')->where('other.is_cover', true))),
        ]);
    }

    public function cover(): ?ProjectImage
    {
        return $this->photos->firstWhere('is_cover', true) ?? $this->photos->first();
    }

    /** @return Collection<int, ProjectImage> */
    public function gallery(string $kind): Collection
    {
        return $this->photos->where('kind', $kind)->values();
    }

    public function url(?string $locale = null): string
    {
        return lroute('projects.show', ['project' => $this->slug], $locale);
    }

    public function place(?string $locale = null): string
    {
        $locale ??= app()->getLocale();
        $country = __("site.countries.{$this->country}", [], $locale);

        return implode($locale === 'ar' ? '، ' : ', ', array_filter([$this->t('city', $locale), $country]));
    }

    /** The client as a visitor may read it. A client from the list is named only after they agreed to appear on the site. */
    public function clientLabel(): string
    {
        if (! $this->client) {
            return $this->client_name;
        }

        return $this->client->mayBeNamed() ? $this->client->displayName() : '';
    }

    /** Share of the fields a finished case study needs, for the readiness screen. */
    public function completeness(): array
    {
        $checks = [
            'title_ar' => $this->title_ar !== '',
            'tagline_en' => $this->tagline_en !== '',
            'tagline_ar' => $this->tagline_ar !== '',
            'story_en' => filled($this->story_en),
            'story_ar' => filled($this->story_ar),
            'scope_en' => $this->scope_en !== '',
            'city_en' => $this->city_en !== '',
            'year' => $this->year !== null,
            'cover' => $this->photos->contains('is_cover', true),
            'three_photos' => $this->photos->count() >= 3,
            'alt_text' => $this->photos->isNotEmpty() && $this->photos->every(fn ($p) => $p->alt_en !== '' && $p->alt_ar !== ''),
            'permission' => $this->permission() === 'approved',
        ];

        return [
            'percent' => (int) round(100 * count(array_filter($checks)) / count($checks)),
            'missing' => array_keys(array_filter($checks, fn ($ok) => ! $ok)),
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Project $p) {
            if ($p->exists && ! $p->isDirty('slug')) {
                return;
            }
            $base = str($p->slug ?: $p->title_en)->slug()->toString() ?: 'project';
            for ($n = 1, $slug = ''; $slug === '' || static::where('slug', $slug)->whereKeyNot($p->id)->exists(); $n++) {
                $end = $n > 1 ? "-{$n}" : '';
                $slug = rtrim(substr($base, 0, 120 - strlen($end)), '-').$end;
            }
            $p->slug = $slug;
        });
    }
}
