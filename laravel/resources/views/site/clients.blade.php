@extends('layouts.site')
@section('content')
<div class="wrap page-head">
    <x-crumbs :items="$seo->crumbs" />
    <h1 class="h-page">{{ copy_text('clients.title') }}</h1>
    <p class="lead">{{ copy_text($clients->isEmpty() ? 'clients.soon' : 'clients.intro') }}</p>
    @if ($clients->isEmpty())<p><a class="btn btn-ink" href="{{ lroute('projects') }}">{{ copy_text('home.projects_all') }}</a></p>@endif
</div>
@if ($clients->isNotEmpty())<div class="wrap clients-page"><x-client-tiles :clients="$clients" /></div>@endif
@if ($testimonials->isNotEmpty())
<section class="wrap quotes" aria-labelledby="quotes-title">
    <h2 class="h-section" id="quotes-title">{{ copy_text('clients.testimonials') }}</h2>
    @foreach ($testimonials as $t)
        <figure class="quote"><blockquote>{{ $t->t('quote') }}</blockquote><figcaption><strong>{{ $t->author }}</strong> {{ comma([$t->t('role'), $t->company]) }}</figcaption></figure>
    @endforeach
</section>
@endif
<x-plan-band />
@endsection
