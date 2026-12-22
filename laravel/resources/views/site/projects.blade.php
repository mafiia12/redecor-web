@extends('layouts.site')
@php
    use App\Support\SiteData;
    $active = array_filter($filters);
    $here = $category ? $category->url() : lroute('projects');
@endphp
@section('content')
<div class="wrap page-head">
    <x-crumbs :items="$seo->crumbs" />
    <h1 class="h-page">{{ $category ? $category->t('name') : copy_text('projects.title') }}</h1>
    <p class="lead">{{ $category ? $category->t('intro') : copy_text('projects.intro') }}</p>
</div>

@if (! $category && $hero = SiteData::slot('projects-hero'))<figure class="case-cover"><x-photo :image="$hero->image" :alt="$hero->alt()" :position="$hero->position()" sizes="100vw" :eager="true" /></figure>@endif
<div class="wrap"><x-category-boxes :current="$category" /></div>

<section class="wrap listing" id="list" aria-labelledby="list-title">
    <div class="head">
        <h2 class="h-section" id="list-title">{{ $category ? SiteData::countLabel('projects.count', $total) : copy_text('projects.all_title') }}</h2>
        @if ($category)<a class="link" href="{{ lroute('projects') }}">{{ copy_text('projects.back') }}</a>@endif
    </div>

    @if ($total > 6 || $active)
    <form class="filters" method="get" action="{{ $here }}#list" role="search">
        <label class="field"><span>{{ copy_text('projects.search') }}</span><input type="search" name="q" value="{{ $filters['q'] }}" placeholder="{{ copy_text('projects.search_placeholder') }}" maxlength="60"></label>
        @if ($countries->count() > 1)
        <label class="field"><span>{{ copy_text('projects.country') }}</span>
            <select name="country"><option value="">{{ copy_text('projects.any') }}</option>@foreach ($countries as $c)<option value="{{ $c }}" @selected($filters['country'] === $c)>{{ __("site.countries.{$c}") }}</option>@endforeach</select></label>
        @endif
        @if ($types->count() > 1)
        <label class="field"><span>{{ copy_text('projects.type') }}</span>
            <select name="type"><option value="">{{ copy_text('projects.any') }}</option>@foreach ($types as $t)<option value="{{ $t }}" @selected($filters['type'] === $t)>{{ __("site.types.{$t}") }}</option>@endforeach</select></label>
        @endif
        <button class="btn btn-ink">{{ copy_text('projects.apply') }}</button>
        @if ($active)<a class="link" href="{{ $here }}#list">{{ copy_text('projects.clear') }}</a>@endif
    </form>
    @endif

    @if ($projects->isNotEmpty())
        <div class="grid">
            @foreach ($projects as $p)<x-project-tile :project="$p" :eager="false" />@endforeach
        </div>
    @else
        <div class="empty">
            <h3 class="h-small">{{ copy_text($active ? 'projects.none_title' : 'projects.soon_title') }}</h3>
            <p>{{ copy_text($active ? 'projects.none_text' : 'projects.soon_text') }}</p>
            <a class="btn btn-ink" href="{{ $active ? $here : lroute('contact') }}">{{ copy_text($active ? 'projects.clear' : 'plan.button') }}</a>
        </div>
    @endif
</section>

@if ($pair ?? null)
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
<x-plan-band />
@endsection
