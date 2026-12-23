<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Throwable;

class Image extends Model
{
    /** Where photos went, one move a line. Kept outside the database, so that an older database finds its photos. */
    public const MOVES = 'photo-moves.log';

    protected $guarded = [];

    protected $casts = ['widths' => 'array', 'unused_since' => 'datetime'];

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

    /** Moves the files to a new address that nobody has seen. The old one answers 404 from now on. */
    public function changeAddress(): void
    {
        $disk = Storage::disk('public');
        $old = $this->key;
        $new = bin2hex(random_bytes(16));
        if (! $disk->directoryExists($old) || ! $disk->move($old, $new)) {
            return;
        }
        try {
            $this->update(['key' => $new]);
        } catch (Throwable $e) {
            $disk->move($new, $old);
            throw $e;
        }
        Storage::disk('local')->append(self::MOVES, "{$old} {$new}");
    }

    protected static function booted(): void
    {
        static::deleted(fn (Image $image) => Storage::disk('public')->deleteDirectory($image->key));
    }
}
