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

if (! function_exists('old_text')) {
    /** What the visitor typed before the form came back. Anything that is not plain text counts as empty. */
    function old_text(string $field, ?string $default = ''): string
    {
        $value = old($field, $default);

        return is_scalar($value) ? (string) $value : '';
    }
}

if (! function_exists('panel_url')) {
    /** A panel link for e-mails. It uses the address in APP_URL, never the one the visitor's request claimed. */
    function panel_url(string $path): string
    {
        return rtrim((string) config('app.url'), '/').'/admin/'.ltrim($path, '/');
    }
}

if (! function_exists('bare_host')) {
    /** A host without "www." and in small letters. With and without it is the same site. */
    function bare_host(?string $host): string
    {
        return preg_replace('/^www\./', '', strtolower((string) $host));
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
