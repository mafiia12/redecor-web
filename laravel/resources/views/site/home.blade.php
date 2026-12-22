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
            <a class="btn btn-light" href="{{ lroute('projects') }}">{{ copy_text('home.explore') }}</a>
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

@if ($projects->isNotEmpty())
<section class="selected wrap" aria-labelledby="selected-title">
    <div class="head">
        <h2 class="h-section" id="selected-title">{{ copy_text('home.projects_title') }}</h2>
        <ul class="sectors">@foreach (SiteData::categories() as $c)<li><a href="{{ $c->url() }}">{{ $c->t('name') }}</a></li>@endforeach</ul>
    </div>
    <div class="selected-grid" data-count="{{ $projects->count() }}">
        @foreach ($projects as $p)
            <x-project-tile :project="$p" :sizes="$loop->first ? '(min-width: 900px) 58vw, 100vw' : '(min-width: 900px) 38vw, 100vw'" />
        @endforeach
    </div>
    <p class="more"><a class="btn btn-line" href="{{ lroute('projects') }}">{{ copy_text('home.projects_all') }}</a></p>
</section>
@else
<section class="selected wrap" aria-labelledby="selected-title">
    <div class="head"><h2 class="h-section" id="selected-title">{{ copy_text('nav.projects') }}</h2></div>
    <x-category-boxes heading="h3" />
</section>
@endif

@if ($pair)
<section class="pair wrap" aria-labelledby="pair-title">
    <div class="arch">
        <figure class="arch-half arch-start">
            <span class="arch-frame"><x-photo :image="$pair['render']->image" :alt="$pair['render']->alt()" :position="$pair['render']->position()" sizes="(min-width: 900px) 36vw, 50vw" :width="960" /></span>
            <figcaption>{{ copy_text('project.render') }}</figcaption>
        </figure>
        <figure class="arch-half arch-end">
            <span class="arch-frame"><x-photo :image="$pair['executed']->image" :alt="$pair['executed']->alt()" :position="$pair['executed']->position()" sizes="(min-width: 900px) 36vw, 50vw" :width="960" /></span>
            <figcaption>{{ copy_text('project.executed') }}</figcaption>
        </figure>
    </div>
    <div class="pair-text">
        <h2 class="h-section" id="pair-title">{{ copy_text('home.pair_title') }}</h2>
        <p>{{ copy_text('home.pair_text', ['project' => $pair['project']->t('title')]) }}</p>
        <a class="link" href="{{ $pair['project']->url() }}">{{ copy_text('home.pair_link') }}</a>
    </div>
</section>
@endif

<section class="services" aria-labelledby="services-title">
    <div class="wrap head"><h2 class="h-section" id="services-title">{{ copy_text('home.services_title') }}</h2></div>
    <ul class="panels">
        @foreach ($services as $s)
            @php($img = collect([$s->image, $s->heroImage])->first(fn ($i) => SiteData::mayShow($i)))
            <li @class(['panel', 'no-photo' => ! $img])>
                <a href="{{ $s->url() }}">
                    @if ($img)<x-photo :image="$img" sizes="(min-width: 900px) 45vw, 100vw" :width="960" />@endif
                    <span class="panel-text">
                        <span class="panel-name">{{ $s->t('name') }}</span>
                        <span class="panel-more"><span>{{ $s->t('tagline') ?: $s->t('body') }}</span></span>
                    </span>
                </a>
            </li>
        @endforeach
    </ul>
</section>

<section class="how wrap" aria-labelledby="how-title">
    <h2 class="h-section" id="how-title">{{ copy_text('home.how_title') }}</h2>
    {{-- Photos appear here only when all three are chosen, so the columns stay level. --}}
    @php($stepPhotos = collect([1, 2, 3])->map(fn ($i) => SiteData::slot("how-we-work-{$i}"))->filter())
    <ol class="steps">
        @foreach ([1, 2, 3] as $i)
            <li>@if ($stepPhotos->count() === 3)<x-photo :image="$stepPhotos[$i - 1]->image" :alt="$stepPhotos[$i - 1]->alt()" :position="$stepPhotos[$i - 1]->position()" sizes="(min-width: 900px) 24vw, 100vw" :width="960" />@endif<span class="step-n" aria-hidden="true">{{ $i }}</span><h3 class="h-small">{{ copy_text("how.step{$i}_title") }}</h3><p>{{ copy_text("how.step{$i}_text") }}</p></li>
        @endforeach
    </ol>
</section>

@if ($clients->isNotEmpty())
<section class="home-clients wrap" aria-labelledby="clients-title">
    <div class="head">
        <h2 class="h-section" id="clients-title">{{ copy_text('home.clients_title') }}</h2>
        <a class="link" href="{{ lroute('clients') }}">{{ copy_text('home.clients_link') }}</a>
    </div>
    <x-client-tiles :clients="$clients" />
</section>
@endif

<x-plan-band />
@endsection
