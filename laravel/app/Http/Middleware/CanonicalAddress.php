<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/** Sends http and the address with or without "www" to the one in APP_URL. Other hosts, such as a trial subdomain, are left alone. */
class CanonicalAddress
{
    public function handle(Request $request, Closure $next)
    {
        $url = parse_url((string) config('app.url'));
        if (! app()->environment('local') && $request->isMethodSafe() && isset($url['host']) && ! $request->is('.well-known/*')) {
            $sameSite = bare_host($request->getHost()) === bare_host($url['host']);
            $toHttps = ($url['scheme'] ?? '') === 'https' && ! $request->isSecure() && config('redecor.force_https');
            if ($sameSite && ($toHttps || $request->getHost() !== strtolower($url['host']))) {
                return redirect()->away(rtrim((string) config('app.url'), '/').$request->getRequestUri(), 301);
            }
        }

        return $next($request);
    }
}
