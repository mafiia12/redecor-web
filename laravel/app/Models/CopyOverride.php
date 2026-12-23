<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use App\Support\Copy;
use Illuminate\Database\Eloquent\Model;

class CopyOverride extends Model
{
    use Audited;

    protected $guarded = [];

    protected static function booted(): void
    {
        static::saved(fn () => Copy::flush());
        static::deleted(fn () => Copy::flush());
    }
}
