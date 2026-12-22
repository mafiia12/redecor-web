<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** History of an enquiry. Rows are added, never edited. */
class EnquiryEvent extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = [];

    protected $casts = ['created_at' => 'datetime'];

    protected static function booted(): void
    {
        static::updating(fn () => false);
    }
}
