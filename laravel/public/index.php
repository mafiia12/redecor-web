<?php

use Illuminate\Foundation\Application;
use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

/*
 * This folder is either the "public" folder inside the application, or a copy of it placed in public_html. In the
 * second case the application stays outside the web folder, in a folder named "redecor-web" next to public_html.
 */
$base = is_file(dirname(__DIR__).'/bootstrap/app.php') ? dirname(__DIR__) : null;
for ($dir = dirname(__DIR__), $i = 0; $base === null && $i < 4; $i++, $dir = dirname($dir)) {
    if (is_file($dir.'/redecor-web/bootstrap/app.php')) {
        $base = $dir.'/redecor-web';
    }
}

if ($base === null || ! is_file($base.'/.env')) {
    http_response_code(503);
    header('Retry-After: 3600');
    header('Content-Type: text/html; charset=utf-8');
    exit('<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width"><meta name="robots" content="noindex"><title>RE DECOR &amp; MORE</title><body style="font:18px/1.8 Tahoma,sans-serif;margin:20vh auto;max-width:30em;padding:0 20px;text-align:center"><p dir="rtl">الموقع بيتجهّز. ارجع لنا بعد شوية.</p><p>The website is being set up. Please come back soon.</p>');
}

// Is the application in maintenance mode?
if (file_exists($maintenance = $base.'/storage/framework/maintenance.php')) {
    require $maintenance;
}

require $base.'/vendor/autoload.php';

/** @var Application $app */
$app = require_once $base.'/bootstrap/app.php';
$app->usePublicPath(__DIR__);

$app->handleRequest(Request::capture());
