<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class SecurityHeaders
{
    public function handle(Request $request, Closure $next)
    {
        $nonce = base64_encode(random_bytes(16));
        $request->attributes->set('csp_nonce', $nonce);
        $response = $next($request);

        $headers = [
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'DENY',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
            'Permissions-Policy' => 'camera=(), microphone=(), geolocation=(), payment=()',
            'Cross-Origin-Opener-Policy' => 'same-origin',
        ];
        $isStaff = $request->is('admin', 'admin/*', 'livewire*');
        // The admin panel (Livewire and Alpine) evaluates expressions in the browser. The public pages do not need that.
        $headers['Content-Security-Policy'] = $isStaff
            ? "default-src 'self'; script-src 'self' 'unsafe-inline' 'unsafe-eval'; style-src 'self' 'unsafe-inline'; img-src 'self' data: blob:; font-src 'self' data:; connect-src 'self'; worker-src 'self' blob:; frame-ancestors 'none'; base-uri 'self'; form-action 'self'; object-src 'none'"
            : "default-src 'none'; script-src 'self' 'nonce-{$nonce}'; style-src 'self'; style-src-attr 'unsafe-inline'; img-src 'self' data:; font-src 'self'; connect-src 'self'; manifest-src 'self'; frame-ancestors 'none'; base-uri 'none'; form-action 'self'; object-src 'none'";

        if ($request->isSecure()) {
            $headers['Strict-Transport-Security'] = 'max-age=15552000';
        }
        // Staging subdomains, staff pages and previews stay out of search results.
        if ($isStaff || $request->getHost() !== config('redecor.primary_host') || $request->attributes->get('previewing')) {
            $headers['X-Robots-Tag'] = 'noindex, nofollow';
        }
        if ($isStaff || $request->attributes->get('previewing')) {
            $headers['Cache-Control'] = 'no-store, private';
        }
        foreach ($headers as $name => $value) {
            $response->headers->set($name, $value);
        }
        $response->headers->remove('X-Powered-By');

        return $response;
    }
}
