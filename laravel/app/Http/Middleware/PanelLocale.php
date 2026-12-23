<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/** The panel is in Arabic, whatever language the public page before it was in. */
class PanelLocale
{
    public function handle(Request $request, Closure $next)
    {
        app()->setLocale('ar');

        return $next($request);
    }
}
