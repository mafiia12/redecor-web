@php
    // An error page must work even when the database is down, so it reads only the language files.
    $code = $code ?? 500;
    $ar = request()->is('ar', 'ar/*');
    $l = $ar ? 'ar' : 'en';
    $t = fn (string $k) => __("site.{$k}", [], $l);
    $css = public_path('css/site.css');
@endphp
<!doctype html>
<html lang="{{ $l }}" dir="{{ $ar ? 'rtl' : 'ltr' }}">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex">
<title>{{ $t("errors.{$code}_title") }} | {{ $t('brand') }}</title>
<link rel="icon" href="/favicon.svg" type="image/svg+xml">
<link rel="stylesheet" href="/css/site.css?v={{ is_file($css) ? substr(md5_file($css), 0, 8) : 0 }}">
</head>
<body class="error-page">
<main>
    <a class="error-logo" href="{{ $ar ? '/ar' : '/' }}"><x-logo :title="$t('brand')" /></a>
    <h1 class="h-page">{{ $t("errors.{$code}_title") }}</h1>
    <p class="lead">{{ $t("errors.{$code}_text") }}</p>
    <p class="error-links">
        @if ($code !== 503)
        <a class="btn btn-ink" href="{{ $ar ? '/ar' : '/' }}">{{ $t('errors.home') }}</a>
        <a class="btn btn-line" href="{{ $ar ? '/ar/projects' : '/projects' }}">{{ $t('errors.projects') }}</a>
        @endif
    </p>
</main>
</body>
</html>
