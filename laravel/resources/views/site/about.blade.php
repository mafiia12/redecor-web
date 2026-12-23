@extends('layouts.site')
@php
    use App\Support\SiteData;
    $l = app()->getLocale();
    $wide = SiteData::slot('about-wide');
    $detail = SiteData::slot('about-hero');
@endphp
@section('content')
<div class="wrap page-head">
    <x-crumbs :items="$seo->crumbs" />
    <h1 class="h-page">{{ copy_text('about.title') }}</h1>
</div>
<section class="wrap about-intro">
    <p class="h-section">{{ copy_text('about.lead') }}</p>
    <div class="about-text">
        <p class="lead">{{ copy_text('about.p1') }}</p>
        <p>{{ copy_text('about.p2') }}</p>
        @if ($doc = SiteData::profile())<a class="link" href="{{ route('documents.show', 'company-profile') }}" data-hit="profile">{{ copy_text('about.profile', ['size' => \Illuminate\Support\Number::fileSize($doc->size, 1)]) }}</a>@endif
    </div>
</section>
@if ($wide)<figure class="case-cover"><x-photo :image="$wide->image" :alt="$wide->alt()" :position="$wide->position()" sizes="100vw" /></figure>@endif
<section class="wrap vision">
    <div><h2 class="h-small">{{ copy_text('about.vision_title') }}</h2><p class="h-section">{{ copy_text('about.vision') }}</p></div>
    <div><h2 class="h-small">{{ copy_text('about.mission_title') }}</h2><p class="h-section">{{ copy_text('about.mission') }}</p></div>
</section>
<section class="wrap scope">
    <div class="scope-head"><h2 class="h-section">{{ copy_text('about.divisions_title') }}</h2></div>
    <dl class="scope-list">
        @foreach ([1 => 'design', 2 => 'execution', 3 => 'contracting', 4 => 'bd'] as $i => $team_slot)<div>@if ($p = SiteData::slot("division-{$team_slot}"))<x-photo :image="$p->image" :alt="$p->alt()" :position="$p->position()" sizes="(min-width: 900px) 30vw, 100vw" :width="960" />@endif<dt>{{ copy_text("about.division{$i}_title") }}</dt><dd>{{ copy_text("about.division{$i}_text") }}</dd></div>@endforeach
    </dl>
</section>
@if ($team->isNotEmpty())
<section class="wrap scope">
    <div class="scope-head"><h2 class="h-section">{{ copy_text('about.team_title') }}</h2></div>
    <ul class="team">
        @foreach ($team as $m)
            <li>@if (SiteData::mayShow($m->image))<x-photo :image="$m->image" :alt="$m->t('name')" sizes="240px" :width="480" />@endif<strong>{{ $m->t('name') }}</strong><span>{{ $m->t('title') }}</span></li>
        @endforeach
    </ul>
</section>
@endif
@if ($detail)<figure class="wrap about-detail"><x-photo :image="$detail->image" :alt="$detail->alt()" :position="$detail->position()" sizes="(min-width: 900px) 60vw, 100vw" /></figure>@endif
@if ($faq->isNotEmpty())
<section class="wrap scope" aria-labelledby="faq-title">
    <div class="scope-head"><h2 class="h-section" id="faq-title">{{ copy_text('about.faq_title') }}</h2></div>
    <div class="faq">@foreach ($faq as $f)<details><summary>{{ $f["q_{$l}"] }}</summary><p>{{ $f["a_{$l}"] }}</p></details>@endforeach</div>
</section>
@endif
<x-plan-band />
@endsection
