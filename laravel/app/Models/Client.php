<?php

namespace App\Models;

use App\Models\Concerns\Approvable;
use App\Models\Concerns\Audited;
use App\Models\Concerns\ShowsPhotos;
use App\Services\PhotoGuard;
use App\Support\Visibility;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Client extends Model
{
    use Approvable, Audited, ShowsPhotos;

    protected const PHOTOS = ['logo_image_id'];

    public const APPROVAL_SUBJECT = 'client';

    public const REQUIRED_APPROVAL = 'logo_usage_permission';

    public const PERMISSION_COLUMN = 'logo_permission';

    protected $guarded = [];

    protected $casts = ['published' => 'boolean'];

    public function logo(): BelongsTo
    {
        return $this->belongsTo(Image::class, 'logo_image_id');
    }

    protected function photoIds(): array
    {
        return array_filter([$this->logo_image_id]);
    }

    public function publishBlocker(): ?string
    {
        return $this->logo_image_id ? null : __('admin.needs_logo');
    }

    public function projects(): HasMany
    {
        return $this->hasMany(Project::class);
    }

    public function displayName(?string $locale = null): string
    {
        return ($locale ?? app()->getLocale()) === 'ar' && $this->name_ar !== '' ? $this->name_ar : $this->name;
    }

    /** The same rule as the list of clients: published with an approval, or a preview. */
    public function mayBeNamed(): bool
    {
        return Visibility::previewing() || ($this->published && (! config('redecor.enforce_approvals') || $this->permission() === 'approved'));
    }

    /** What the current visitor may see: approved logos, or everything real while previewing. */
    public function scopeVisible(Builder $q): Builder
    {
        $q->whereNotNull('logo_image_id')->where('name', 'not like', '%[%');
        if (Visibility::previewing()) {
            return $q;
        }

        return $q->publiclyVisible();
    }

    public function scopePubliclyVisible(Builder $q): Builder
    {
        $q->whereNotNull('logo_image_id')->where('name', 'not like', '%[%')->where('published', true);

        return config('redecor.enforce_approvals') ? $q->where('logo_permission', 'approved') : $q;
    }

    protected static function booted(): void
    {
        // A deleted client must not come back as plain text on the pages of their projects, however the name was typed there.
        static::deleting(function (Client $c) {
            $c->projects()->update(['client_name' => '']);
        });
        // Nothing would tie the old logo to the missing approval any more, so it leaves the other places that use it.
        static::updated(function (Client $c) {
            if ($c->wasChanged('logo_image_id') && ! $c->isPublic()) {
                app(PhotoGuard::class)->dropFromPlaces([$c->getOriginal('logo_image_id')]);
            }
        });
    }
}
