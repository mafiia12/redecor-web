<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;

class Redirect extends Model
{
    use Audited;

    protected $guarded = [];

    protected $casts = ['is_active' => 'boolean', 'code' => 'integer', 'hits' => 'integer'];

    public static function clean(string $path): string
    {
        // Browsers send Arabic addresses encoded. People type and read them as they are.
        return '/'.trim(rawurldecode(parse_url($path, PHP_URL_PATH) ?: ''), '/');
    }

    protected static function booted(): void
    {
        static::saving(function (Redirect $r) {
            $r->from_path = static::clean($r->from_path);
            $isLocalPath = str_starts_with($r->to_path, '/') && ! str_starts_with($r->to_path, '//');
            if (! $isLocalPath && ! str_starts_with($r->to_path, 'https://')) {
                throw ValidationException::withMessages(['to_path' => __('admin.redirect_target')]);
            }
            if ($r->from_path === static::clean($r->to_path) && $isLocalPath) {
                throw ValidationException::withMessages(['to_path' => __('admin.redirect_loop')]);
            }
        });
        static::saved(fn () => Cache::forget('redirects'));
        static::deleted(fn () => Cache::forget('redirects'));
    }
}
