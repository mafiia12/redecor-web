@php
    use App\Models\Setting;
    use App\Support\Locale;
    use App\Support\SiteData;
    $locale = Locale::current();
    $other = Locale::other();
    $v = fn (string $f) => asset($f).'?v='.substr(md5_file(public_path($f)) ?: '0', 0, 8);
    $waContext = trim($__env->yieldContent('wa')) ?: copy_text('whatsapp.hello');
    $overHero = trim($__env->yieldContent('header')) === 'over';
@endphp
<!doctype html>
<html lang="{{ $locale }}" dir="{{ Locale::dir() }}" class="no-js">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title>{{ $seo->title }}</title>
<meta name="description" content="{{ $seo->description }}">
@if (! $seo->index)<meta name="robots" content="noindex, follow">@endif
<link rel="canonical" href="{{ $seo->canonical() }}">
@foreach ($seo->urls as $lang => $url)
<link rel="alternate" hreflang="{{ $lang }}" href="{{ $url }}">
@endforeach
<link rel="alternate" hreflang="x-default" href="{{ $seo->urls['en'] }}">
<meta property="og:type" content="website">
<meta property="og:site_name" content="{{ copy_text('brand') }}">
<meta property="og:locale" content="{{ $locale === 'ar' ? 'ar_EG' : 'en_US' }}">
<meta property="og:locale:alternate" content="{{ $locale === 'ar' ? 'en_US' : 'ar_EG' }}">
<meta property="og:title" content="{{ $seo->title }}">
<meta property="og:description" content="{{ $seo->description }}">
<meta property="og:url" content="{{ $seo->canonical() }}">
<meta property="og:image" content="{{ $seo->image ?? url('/brand/og-default.png') }}">
<meta name="twitter:card" content="summary_large_image">
<meta name="theme-color" content="#1E2022">
<link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
<link rel="icon" href="{{ asset('favicon.ico') }}" sizes="32x32">
<link rel="apple-touch-icon" href="{{ asset('apple-touch-icon.png') }}">
<link rel="preload" href="{{ asset($locale === 'ar' ? 'fonts/alexandria-ar.woff2' : 'fonts/archivo.woff2') }}" as="font" type="font/woff2" crossorigin>
@if ($locale === 'ar')<link rel="preload" href="{{ asset('fonts/plex-ar-400.woff2') }}" as="font" type="font/woff2" crossorigin>@endif
@stack('head')
<link rel="stylesheet" href="{{ $v('css/site.css') }}">
<script nonce="{{ request()->attributes->get('csp_nonce') }}">document.documentElement.className='js';try{if(localStorage.getItem('look')==='light')document.documentElement.dataset.theme='light'}catch(e){}</script>
<script src="{{ $v('js/site.js') }}" defer></script>
<script type="application/ld+json" nonce="{{ request()->attributes->get('csp_nonce') }}">{!! $seo->jsonLd() !!}</script>
{{-- Resting on a link prepares that page in the background, so it opens at once. Only public pages, and browsers that don't know it skip it. --}}
<script type="speculationrules" nonce="{{ request()->attributes->get('csp_nonce') }}">{"prerender":[{"where":{"href_matches":["/","/ar","/ar/*","/projects","/projects/*","/services","/services/*","/clients","/about","/contact"]},"eagerness":"moderate"}]}</script>
</head>
<body @class(['over-hero' => $overHero, 'page-'.trim($__env->yieldContent('page', 'inner'))]) data-lang="{{ $locale }}">
<a class="skip" href="#main">{{ copy_text('skip') }}</a>

<header @class(['bar', 'is-top' => $overHero]) id="bar">
    <button class="bars" type="button" id="menu-open" aria-expanded="false" aria-controls="menu">
        <span class="bars-icon" aria-hidden="true"><i></i><i></i><i></i></span>
        <span class="bars-text">{{ copy_text('nav.menu') }}</span>
    </button>
    <a class="brand" href="{{ lroute('home') }}"><x-logo :title="copy_text('brand')" /></a>
    <div class="bar-end">
        <a class="lang" href="{{ $seo->urls[$other] }}" lang="{{ $other }}" hreflang="{{ $other }}"><span aria-hidden="true">{{ copy_text('nav.language') }}</span><span class="sr-only">{{ copy_text('nav.language_label') }}</span></a>
        <button class="bar-theme" type="button" data-theme-toggle aria-label="{{ copy_text('nav.theme') }}"><x-glyph name="theme" /></button>
        <a class="bar-cta" href="{{ lroute('contact') }}"><span class="cta-full">{{ copy_text('nav.plan') }}</span><span class="cta-short">{{ copy_text('nav.plan_short') }}</span></a>
    </div>
</header>

<div class="menu" id="menu" role="dialog" aria-modal="true" aria-label="{{ copy_text('nav.main') }}" hidden>
    <div class="menu-top">
        <button class="menu-close" type="button" id="menu-close"><x-glyph name="close" /><span>{{ copy_text('nav.close') }}</span></button>
        <a class="menu-brand" href="{{ lroute('home') }}"><x-logo :title="copy_text('brand')" /></a>
        <button class="theme-toggle" type="button" data-theme-toggle aria-label="{{ copy_text('nav.theme') }}"><x-glyph name="theme" /></button>
    </div>
    <nav class="menu-nav" aria-label="{{ copy_text('nav.main') }}">
        <ul class="menu-main">
            <li><a href="{{ lroute('home') }}" @if (request()->routeIs('*.home')) aria-current="page" @endif>{{ copy_text('nav.home') }}</a></li>
            <li>
                <a href="{{ lroute('projects') }}" @if (request()->routeIs('*.projects')) aria-current="page" @endif>{{ copy_text('nav.projects') }}</a>
                <ul>@foreach (SiteData::categories() as $c)<li><a href="{{ $c->url() }}">{{ $c->t('name') }}</a></li>@endforeach</ul>
            </li>
            <li>
                <a href="{{ lroute('services') }}" @if (request()->routeIs('*.services')) aria-current="page" @endif>{{ copy_text('nav.services') }}</a>
                <ul>@foreach (SiteData::services() as $s)<li><a href="{{ $s->url() }}">{{ $s->t('name') }}</a></li>@endforeach</ul>
            </li>
            <li><a href="{{ lroute('about') }}" @if (request()->routeIs('*.about')) aria-current="page" @endif>{{ copy_text('nav.about') }}</a></li>
            <li><a href="{{ lroute('contact') }}" @if (request()->routeIs('*.contact')) aria-current="page" @endif>{{ copy_text('nav.plan') }}</a></li>
        </ul>
    </nav>
    <div class="menu-side">
        {{-- Clients have their own box and their own icon, apart from the rest of the menu. --}}
        <a class="menu-clients" href="{{ lroute('clients') }}" @if (request()->routeIs('*.clients')) aria-current="page" @endif><x-glyph name="clients" width="34" height="34" /><span>{{ copy_text('nav.clients') }}</span></a>
        @if ($office = SiteData::offices()->first())
            <div class="menu-contact">
                @if ($office->field('phone'))<a href="tel:{{ preg_replace('/\s+/', '', $office->field('phone')) }}" dir="ltr" data-hit="phone">{{ $office->field('phone') }}</a>@endif
                @if ($office->field('email'))<a href="mailto:{{ $office->field('email') }}" data-hit="email">{{ $office->field('email') }}</a>@endif
            </div>
        @endif
        <x-social-links />
    </div>
</div>

<main id="main" tabindex="-1">
@yield('content')
</main>

<footer class="foot">
    <div class="foot-top">
        <div class="foot-brand">
            <a href="{{ lroute('home') }}"><x-logo :title="copy_text('brand')" /></a>
            <p>{{ copy_text('footer.line') }}</p>
        </div>
        <nav class="foot-col" aria-label="{{ copy_text('footer.pages') }}">
            <h2>{{ copy_text('footer.pages') }}</h2>
            <ul>
                @foreach (['projects', 'services', 'clients', 'about', 'contact'] as $n)<li><a href="{{ lroute($n) }}">{{ copy_text($n === 'contact' ? 'nav.plan' : "nav.{$n}") }}</a></li>@endforeach
            </ul>
        </nav>
        <nav class="foot-col" aria-label="{{ copy_text('footer.services') }}">
            <h2>{{ copy_text('footer.services') }}</h2>
            <ul>@foreach (SiteData::services() as $s)<li><a href="{{ $s->url() }}">{{ $s->t('name') }}</a></li>@endforeach</ul>
        </nav>
        <div class="foot-col foot-contact">
            <h2>{{ copy_text('footer.contact') }}</h2>
            @foreach (SiteData::offices() as $office)
                <address>
                    @if ($office->field('phone'))<a class="foot-phone" href="tel:{{ preg_replace('/\s+/', '', $office->field('phone')) }}" data-hit="phone"><bdi dir="ltr">{{ $office->field('phone') }}</bdi></a>@endif
                    @if ($office->field('email'))<a href="mailto:{{ $office->field('email') }}" data-hit="email">{{ $office->field('email') }}</a>@endif
                    <span class="pre">{{ $office->field('address') }}</span>
                    @if ($office->field('maps_url'))<a class="foot-map" href="{{ $office->field('maps_url') }}" target="_blank" rel="noopener"><x-glyph name="pin" width="20" height="20" />{{ copy_text('contact.maps') }}<span class="sr-only"> {{ copy_text('footer.opens_new') }}</span></a>@endif
                </address>
            @endforeach
        </div>
    </div>
    <div class="foot-social">
        <h2>{{ copy_text('footer.follow') }}</h2>
        <x-social-links :names="true" />
    </div>
    <div class="foot-end">
        <p>{{ copy_text('footer.rights', ['year' => now()->year]) }}</p>
        <ul>
            @if ($doc = SiteData::profile())<li><a href="{{ route('documents.show', 'company-profile') }}" data-hit="profile">{{ copy_text('footer.profile') }}</a></li>@endif
            <li><a href="{{ lroute('privacy') }}">{{ copy_text('footer.privacy') }}</a></li>
            <li><button type="button" class="linkish" data-theme-toggle data-light="{{ copy_text('nav.light') }}" data-dark="{{ copy_text('nav.dark') }}">{{ copy_text('nav.light') }}</button></li>
            @if (config('redecor.portal_url'))<li><a href="{{ config('redecor.portal_url') }}" rel="noopener">{{ copy_text('footer.portal') }}</a></li>@endif
            <li><a href="{{ url('/admin') }}" rel="nofollow">{{ copy_text('footer.staff') }}</a></li>
            <li><a href="#main" class="to-top">{{ copy_text('footer.top') }}</a></li>
        </ul>
    </div>
</footer>

<a class="wa" id="wa" href="{{ SiteData::whatsapp(html_entity_decode($waContext, ENT_QUOTES)) }}" target="_blank" rel="noopener" data-hit="whatsapp" aria-label="{{ copy_text('whatsapp.button') }} {{ copy_text('footer.opens_new') }}"><x-social-icon name="whatsapp" width="28" height="28" /></a>

@if (\App\Support\Visibility::previewing())
<form class="preview-bar" method="post" action="{{ route('preview.exit') }}">@csrf<span>{{ copy_text('preview.bar') }}</span><button>{{ copy_text('preview.exit') }}</button></form>
@endif
@stack('end')
</body>
</html>
