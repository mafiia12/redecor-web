@extends('layouts.site')
@section('page', 'home')
@section('header', 'over')
@php
    use App\Support\SiteData;
    $services = SiteData::services();
    $stats = SiteData::stats();
    $l = app()->getLocale();
    $heroImage = $hero?->image ?? $heroFallback?->image;
    $heroAlt = $hero?->alt() ?? $heroFallback?->alt() ?? '';
    $heroPos = $hero?->position() ?? $heroFallback?->position() ?? '50% 50%';
@endphp
@if ($heroImage)
@push('head')
<link rel="preload" as="image" imagesrcset="{{ $heroImage->srcset() }}" imagesizes="(max-aspect-ratio: 4/5) 180vh, 100vw" fetchpriority="high">
@endpush
@endif
@section('content')
<section @class(['hero', 'hero-plain' => ! $heroImage]) id="hero">
    @if ($heroImage)
        <picture class="hero-photo">
            @if ($heroMobile)<source media="(max-aspect-ratio: 4/5)" srcset="{{ $heroMobile->image->srcset() }}" sizes="100vw" width="{{ $heroMobile->image->width }}" height="{{ $heroMobile->image->height }}">@endif
            <x-photo :image="$heroImage" :alt="$heroAlt" :position="$heroPos" sizes="(max-aspect-ratio: 4/5) 180vh, 100vw" :eager="true" />
        </picture>
    @endif
    <div class="hero-text">
        <h1 class="h-display">{{ copy_text('home.h1') }}</h1>
        <div class="hero-side">
            <p>{{ copy_text('home.sub') }}</p>
            @if ($selected->isNotEmpty())
                <a class="btn btn-light" href="{{ lroute('projects') }}">{{ copy_text('home.explore') }}</a>
            @else
                <a class="btn btn-light" href="{{ lroute('contact') }}">{{ copy_text('nav.plan') }}</a>
            @endif
        </div>
    </div>
</section>

<section class="info wrap">
    <h2 class="h-section">{{ copy_text('home.info_title') }}</h2>
    <div class="info-body">
        <p class="lead">{{ copy_text('home.info_text') }}</p>
        @if ($stats)
            <ul class="stats">@foreach ($stats as $s)<li><strong>{{ $s['value'] }}</strong> {{ $s["label_{$l}"] ?? '' }}</li>@endforeach</ul>
        @endif
        <a class="link" href="{{ lroute('about') }}">{{ copy_text('home.info_link') }}</a>
    </div>
</section>

<section class="services" aria-labelledby="services-title">
    <div class="wrap head"><h2 class="h-section" id="services-title">{{ copy_text('home.services_title') }}</h2></div>
    <ul class="panels" style="--n:{{ $services->count() }}">
        @foreach ($services as $s)
            @php($img = SiteData::serviceImage($s))
            <li @class(['panel', 'no-photo' => ! $img])>
                <a href="{{ $s->url() }}">
                    @if ($img)<x-photo :image="$img" sizes="(min-width: 900px) 42vw, 100vw" :width="960" />@endif
                    <span class="panel-text">
                        <span class="panel-name">{{ $s->t('name') }}</span>
                        <span class="panel-more"><span>{{ $s->t('tagline') ?: $s->t('body') }}</span></span>
                    </span>
                </a>
            </li>
        @endforeach
    </ul>
</section>

@if ($selected->isNotEmpty())
<section class="selected wrap" aria-labelledby="selected-title">
    <div class="head">
        <h2 class="h-section" id="selected-title">{{ copy_text('home.selected_title') }}</h2>
        <a class="link" href="{{ lroute('projects') }}">{{ copy_text('home.projects_all') }}</a>
    </div>
    <div class="selected-grid">
        @foreach ($selected as $project)<x-project-tile :project="$project" />@endforeach
    </div>
</section>
@endif

@if ($homeClients->isNotEmpty())
<section class="home-clients wrap" aria-labelledby="home-clients-title">
    <div class="head">
        <h2 class="h-section" id="home-clients-title">{{ copy_text('home.clients_title') }}</h2>
        <a class="link" href="{{ lroute('clients') }}">{{ copy_text('home.clients_all') }}</a>
    </div>
    <x-client-tiles :clients="$homeClients" />
</section>
@endif

<section class="how" aria-labelledby="how-title">
    {{-- One room that goes from a floor plan to a finished space as the page scrolls (public/js/room.js).
         If the three "How we work" photos are chosen in the panel, they take its place. --}}
    @php($stepPhotos = collect([1, 2, 3])->map(fn ($i) => SiteData::slot("how-we-work-{$i}"))->filter())
    <div @class(['how-stage', 'has-photos' => $stepPhotos->count() === 3]) @if ($stepPhotos->count() === 3) data-photos @else data-room @endif data-step="3">
        @if ($stepPhotos->count() === 3)
            @foreach ($stepPhotos as $p)<x-photo :image="$p->image" :alt="$p->alt()" :position="$p->position()" sizes="(min-width: 900px) 58vw, 100vw" />@endforeach
        @else
            <canvas aria-hidden="true"></canvas>
            <noscript><img class="how-still" src="{{ asset('img/how-we-work.webp') }}" width="1600" height="1360" alt=""></noscript>
        @endif
        <ul class="how-caption" aria-hidden="true">@foreach ([1, 2, 3] as $i)<li>{{ copy_text("how.step{$i}_drawing") }}</li>@endforeach</ul>
        <div class="how-progress" aria-hidden="true"><span class="how-progress-track"><i></i></span><span class="how-progress-n"><b>3</b> / 3</span></div>
    </div>
    <div class="how-text">
        <div class="how-head">
            <h2 class="h-section" id="how-title">{{ copy_text('home.how_title') }}</h2>
            <p class="lead">{{ copy_text('home.how_text') }}</p>
        </div>
        <ol class="how-steps">
            @foreach ([1, 2, 3] as $i)
                <li data-room-step>
                    <span class="step-n" aria-hidden="true">{{ $i }}</span>
                    <div>
                        <h3 class="step-title">{{ copy_text("how.step{$i}_title") }}</h3>
                        <p>{{ copy_text("how.step{$i}_text") }}</p>
                        <h4>{{ copy_text('how.receive') }}</h4>
                        <ul class="step-list">@foreach (array_filter(array_map('trim', explode("\n", copy_text("how.step{$i}_list")))) as $item)<li>{{ $item }}</li>@endforeach</ul>
                    </div>
                </li>
            @endforeach
        </ol>
    </div>
</section>
@push('end')<script src="{{ asset('js/room.js') }}?v={{ substr(md5_file(public_path('js/room.js')), 0, 8) }}" defer></script>@endpush

<x-plan-band />
@endsection
