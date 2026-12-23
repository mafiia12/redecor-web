<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class Image extends Model
{
    protected $guarded = [];

    protected $casts = ['widths' => 'array'];

    protected $attributes = ['widths' => '[]', 'format' => 'webp'];

    public function path(int $width): string
    {
        return "{$this->key}/{$width}.{$this->format}";
    }

    /** Smallest stored file that still covers $width, or the largest one there is. */
    public function url(int $width = 1600): string
    {
        $widths = $this->widths ?: [$this->width];
        sort($widths);
        foreach ($widths as $w) {
            if ($w >= $width) {
                return media_url($this->path($w));
            }
        }

        return media_url($this->path(end($widths)));
    }

    public function srcset(): string
    {
        return collect($this->widths)->map(fn ($w) => media_url($this->path($w))." {$w}w")->implode(', ');
    }

    public function aspect(): float
    {
        return $this->height ? $this->width / $this->height : 1.0;
    }

    public function isUsed(): bool
    {
        $id = $this->id;

        return ProjectImage::where('image_id', $id)->exists()
            || SiteImage::where('image_id', $id)->exists()
            || Client::where('logo_image_id', $id)->exists()
            || Category::where('image_id', $id)->exists()
            || Service::where('image_id', $id)->orWhere('hero_image_id', $id)->exists()
            || TeamMember::where('image_id', $id)->exists();
    }

    protected static function booted(): void
    {
        static::deleted(fn (Image $image) => Storage::disk('public')->deleteDirectory($image->key));
    }
}
