<?php

namespace App\Support;

use App\Models\PreviewLink;

class Visibility
{
    public const SESSION_KEY = 'preview_link';

    /** True for signed-in staff who switched the preview on, and for visitors holding a live preview link. */
    public static function previewing(): bool
    {
        $request = request();
        if ($request->attributes->has('previewing')) {
            return $request->attributes->get('previewing');
        }

        $on = false;
        if ($request->hasSession()) {
            $linkId = $request->session()->get(self::SESSION_KEY);
            $on = ($request->session()->get('staff_preview') && auth()->user()?->is_active)
                || ($linkId && PreviewLink::find($linkId)?->usable() !== null);
        }
        $request->attributes->set('previewing', $on);

        return $on;
    }

    public static function isPlaceholder(?string $text): bool
    {
        return $text !== null && str_contains($text, '[') && str_contains($text, ']');
    }
}
