<?php

namespace App\Support;

use App\Models\CopyOverride;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;

class Copy
{
    public static function get(string $key, array $replace = [], ?string $locale = null): string
    {
        $locale ??= Locale::current();
        $value = self::overrides()[$key]["value_{$locale}"] ?? null;
        if (! filled($value)) {
            return (string) __("site.{$key}", $replace, $locale);
        }
        foreach ($replace as $name => $with) {
            $value = str_replace(":{$name}", (string) $with, $value);
        }

        return $value;
    }

    /** Every text that can be edited, as key => [en, ar] defaults. */
    public static function editable(): array
    {
        $en = Arr::dot(require lang_path('en/site.php'));
        $ar = Arr::dot(require lang_path('ar/site.php'));

        return collect($en)->filter(fn ($v) => is_string($v))
            ->map(fn ($v, $k) => ['en' => $v, 'ar' => is_string($ar[$k] ?? null) ? $ar[$k] : ''])->all();
    }

    public static function flush(): void
    {
        Cache::memo()->forget('copy_overrides');
    }

    private static function overrides(): array
    {
        return Cache::memo()->rememberForever('copy_overrides', fn () => CopyOverride::all(['key', 'value_en', 'value_ar'])->keyBy('key')->toArray());
    }
}
