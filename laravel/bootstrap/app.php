<?php

use App\Http\Middleware\ApplyRedirects;
use App\Http\Middleware\CanonicalAddress;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SetLocale;
use App\Services\OpsAlert;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->append([
            SecurityHeaders::class,
            CanonicalAddress::class,
            ApplyRedirects::class,
        ]);
        // A web server in front of PHP on the same machine or network. Visitors cannot come from these addresses.
        // They may say who the visitor is and whether the visit was secure, but not what this site is called.
        $middleware->trustProxies(
            at: ['127.0.0.1', '::1', '10.0.0.0/8', '172.16.0.0/12', '192.168.0.0/16'],
            headers: Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_PORT | Request::HEADER_X_FORWARDED_PROTO,
        );
        $middleware->alias(['locale' => SetLocale::class]);
        $middleware->validateCsrfTokens(except: ['api/hit']);
        $middleware->redirectGuestsTo('/admin/login');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
        $exceptions->report(function (Throwable $e): void {
            OpsAlert::send('server-error', class_basename($e).(app()->runningInConsole() ? ' in a scheduled task' : ' on /'.request()->path()));
        });
    })->create();
