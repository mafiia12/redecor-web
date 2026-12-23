<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use App\Models\Concerns\Bilingual;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class Testimonial extends Model
{
    use Audited, Bilingual;

    protected $guarded = [];

    protected $casts = ['approved' => 'boolean', 'published' => 'boolean'];

    public function scopeVisible(Builder $q): Builder
    {
        return $q->where('published', true)->where('approved', true)->orderBy('sort_order');
    }

    protected static function booted(): void
    {
        static::saving(function (Testimonial $t) {
            if ($t->published && (! $t->approved || trim((string) $t->approval_note) === '')) {
                throw ValidationException::withMessages(['published' => __('admin.testimonial_needs_approval')]);
            }
        });
    }
}
