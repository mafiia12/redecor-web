<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class SiteDocument extends Model
{
    use Audited;

    protected $guarded = [];

    protected $casts = ['published' => 'boolean', 'size' => 'integer'];

    public static function public(string $slot): ?self
    {
        return static::where('slot', $slot)->where('published', true)->first();
    }

    public function storagePath(): string
    {
        return 'documents/'.$this->stored_name;
    }

    protected static function booted(): void
    {
        static::deleted(fn (SiteDocument $d) => Storage::disk('local')->delete($d->storagePath()));
    }
}
