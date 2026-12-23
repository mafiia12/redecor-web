<?php

namespace App\Http\Middleware;

use App\Models\Redirect;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/** Sends old addresses to their new page. The list is edited from the admin panel. */
class ApplyRedirects
{
    public function handle(Request $request, Closure $next)
    {
        if (! $request->isMethodSafe() || $request->is('admin*', 'livewire*', 'media/*')) {
            return $next($request);
        }
        $path = Redirect::clean($request->getPathInfo());
        $map = Cache::rememberForever('redirects', fn () => Redirect::where('is_active', true)->get(['id', 'from_path', 'to_path', 'code'])->keyBy('from_path')->toArray());

        if ($row = $map[$path] ?? null) {
            Redirect::whereKey($row['id'])->increment('hits');
            [$target, $hash] = array_pad(explode('#', $row['to_path'], 2), 2, null);
            $query = $request->getQueryString();
            $url = $target.($query ? (str_contains($target, '?') ? '&' : '?').$query : '').($hash !== null ? '#'.$hash : '');

            return redirect()->away(str_starts_with($url, '/') ? url('/').$url : $url, $row['code']);
        }
        // One address per page: /projects/ becomes /projects.
        if ($path !== '/' && str_ends_with($request->getPathInfo(), '/')) {
            return redirect()->away(url('/').'/'.trim($request->getPathInfo(), '/').($request->getQueryString() ? '?'.$request->getQueryString() : ''), 301);
        }

        return $next($request);
    }
}
