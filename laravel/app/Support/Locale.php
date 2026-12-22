<?php

namespace App\Support;

class Locale
{
    public static function current(): string
    {
        return in_array(app()->getLocale(), config('redecor.languages'), true) ? app()->getLocale() : 'en';
    }

    public static function other(): string
    {
        return self::current() === 'ar' ? 'en' : 'ar';
    }

    public static function dir(?string $locale = null): string
    {
        return ($locale ?? self::current()) === 'ar' ? 'rtl' : 'ltr';
    }
}
