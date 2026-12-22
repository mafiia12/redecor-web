@extends('layouts.site')
@php(\App\Support\SiteData::services())
@section('content')
<div class="wrap page-head">
    <x-crumbs :items="$seo->crumbs" />
    <h1 class="h-page">{{ copy_text('services.title') }}</h1>
    <p class="lead">{{ copy_text('services.intro') }}</p>
</div>
<div class="wrap service-list">
    @foreach (\App\Support\SiteData::services() as $s)
        @php($img = collect([$s->image, $s->heroImage])->first(fn ($i) => \App\Support\SiteData::mayShow($i)))
        <article @class(['service-row', 'no-photo' => ! $img])>
            @if ($img)<a class="service-photo" href="{{ $s->url() }}" tabindex="-1" aria-hidden="true"><x-photo :image="$img" sizes="(min-width: 1680px) 716px, (min-width: 900px) 43vw, 92vw" :width="1280" /></a>@endif
            <div class="service-text">
                <h2 class="h-section"><a href="{{ $s->url() }}">{{ $s->t('name') }}</a></h2>
                <p class="lead">{{ $s->t('body') }}</p>
                @php($l = app()->getLocale())
                @if ($s->sections)
                    <ul class="inline-list">
                        @foreach ($s->sections as $sec)
                            @if (($sec['anchor'] ?? '') === 'included')@foreach ($sec['items'] ?? [] as $it)<li>{{ $it["title_{$l}"] ?: $it['title_en'] }}</li>@endforeach
                            @else<li><a href="{{ $s->url() }}#{{ $sec['anchor'] ?? '' }}">{{ $sec["title_{$l}"] ?: $sec['title_en'] }}</a></li>@endif
                        @endforeach
                    </ul>
                @endif
                <a class="link" href="{{ $s->url() }}">{{ copy_text('services.open') }}<span class="sr-only">: {{ $s->t('name') }}</span></a>
            </div>
        </article>
    @endforeach
</div>
<x-plan-band />
@endsection
