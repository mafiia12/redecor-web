<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class Setting extends Model
{
    protected $primaryKey = 'key';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $guarded = [];

    protected $casts = ['value' => 'array'];

    /** Saved value, or the default from config/redecor.php. */
    public static function get(string $key): mixed
    {
        $all = Cache::memo()->rememberForever('settings', fn () => static::all()->pluck('value', 'key')->all());

        return array_key_exists($key, $all) ? $all[$key] : config("redecor.defaults.{$key}");
    }

    public static function put(string $key, mixed $value): void
    {
        $old = static::get($key);
        static::updateOrCreate(['key' => $key], ['value' => $value]);
        Cache::memo()->forget('settings');
        if ($old !== $value) {
            AuditLog::record('setting', 'Setting', ['key' => $key]);
        }
    }
}
