<?php

use App\Support\Copy;
use App\Support\Locale;

if (! function_exists('lroute')) {
    /** URL of a public page in the given language (default: the current one). */
    function lroute(string $name, array $params = [], ?string $locale = null): string
    {
        return route(($locale ?? Locale::current()).'.'.$name, $params);
    }
}

if (! function_exists('copy_text')) {
    /** Site text: the version edited in the admin panel, or the one in lang/{locale}/site.php. */
    function copy_text(string $key, array $replace = [], ?string $locale = null): string
    {
        return Copy::get($key, $replace, $locale);
    }
}

if (! function_exists('media_url')) {
    function media_url(string $path): string
    {
        return '/media/'.ltrim($path, '/');
    }
}

if (! function_exists('comma')) {
    /** Joins the non-empty parts with the comma of the current language. */
    function comma(iterable $parts): string
    {
        return collect($parts)->filter(fn ($p) => filled($p))->implode(app()->getLocale() === 'ar' ? '، ' : ', ');
    }
}
