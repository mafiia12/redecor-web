@extends('layouts.site')
@php($l = app()->getLocale())
@section('wa', copy_text('whatsapp.about', ['subject' => $model->t('name')]))
@section('content')
<div class="wrap page-head service-head">
    <div>
        <x-crumbs :items="$seo->crumbs" />
        <h1 class="h-page">{{ $model->t('name') }}</h1>
        @if ($model->t('tagline'))<p class="lead">{{ $model->t('tagline') }}</p>@endif
        <p class="lead">{{ $model->t('body') }}</p>
        <a class="btn btn-ink" href="{{ lroute('contact', ['service' => $model->slug]) }}">{{ copy_text('plan.button') }}</a>
    </div>
    @if ($image)<div class="service-cover"><x-photo :image="$image" sizes="(min-width: 900px) 50vw, 100vw" :eager="true" /></div>@endif
</div>
@foreach ($model->sections ?? [] as $sec)
    <section class="wrap scope" id="{{ $sec['anchor'] ?? 'part-'.$loop->iteration }}">
        <div class="scope-head">
            <h2 class="h-section">{{ ($sec["title_{$l}"] ?? '') ?: ($sec['title_en'] ?? '') }}</h2>
            @if ($t = ($sec["text_{$l}"] ?? '' ?: $sec['text_en'] ?? ''))<p>{{ $t }}</p>@endif
            @if ($p = \App\Support\SiteData::slot('service-'.($sec['anchor'] ?? '')))<x-photo :image="$p->image" :alt="$p->alt()" :position="$p->position()" sizes="(min-width: 900px) 33vw, 100vw" :width="960" />@endif
        </div>
        <dl class="scope-list">
            @foreach ($sec['items'] ?? [] as $it)
                <div><dt>{{ ($it["title_{$l}"] ?? '') ?: ($it['title_en'] ?? '') }}</dt><dd>{{ ($it["text_{$l}"] ?? '') ?: ($it['text_en'] ?? '') }}</dd></div>
            @endforeach
        </dl>
    </section>
@endforeach
@if ($related->isNotEmpty())
<section class="wrap related" aria-labelledby="related-title">
    <div class="head"><h2 class="h-section" id="related-title">{{ copy_text('services.related') }}</h2></div>
    <div class="grid">@foreach ($related as $p)<x-project-tile :project="$p" />@endforeach</div>
</section>
@endif
<nav class="wrap others" aria-labelledby="others-title">
    <h2 class="h-small" id="others-title">{{ copy_text('services.others') }}</h2>
    <ul>@foreach (\App\Support\SiteData::services() as $s)@if ($s->id !== $model->id)<li><a class="h-section" href="{{ $s->url() }}">{{ $s->t('name') }}</a></li>@endif @endforeach</ul>
</nav>
<x-plan-band />
@endsection
