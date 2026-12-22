<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use App\Models\Concerns\Bilingual;
use App\Support\Visibility;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class Office extends Model
{
    use Audited, Bilingual;

    protected $guarded = [];

    protected $casts = ['is_visible' => 'boolean'];

    /** An office with an unfinished "[placeholder]" address, or none at all, never reaches a visitor. */
    public function scopeVisible(Builder $q): Builder
    {
        return $q->where('is_visible', true)->where('address_en', '!=', '')->where('address_en', 'not like', '%[%')->orderBy('sort_order');
    }

    public function field(string $name): string
    {
        $value = in_array($name, ['address', 'hours'], true) ? $this->t($name) : (string) $this->getAttribute($name);

        return Visibility::isPlaceholder($value) ? '' : $value;
    }
}
