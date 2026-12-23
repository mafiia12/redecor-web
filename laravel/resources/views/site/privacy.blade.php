@extends('layouts.site')
@php($email = \App\Support\SiteData::offices()->first()?->field('email') ?: 'info@redecorgroup.com')
@section('content')
<div class="wrap page-head">
    <x-crumbs :items="$seo->crumbs" />
    <h1 class="h-page">{{ copy_text('privacy.title') }}</h1>
    <p class="lead">{{ copy_text('privacy.p1') }}</p>
</div>
<div class="wrap prose">
    @foreach (['collect', 'use', 'cookies', 'rights'] as $k)
        <h2 class="h-small">{{ copy_text("privacy.h_{$k}") }}</h2>
        <p>{{ copy_text("privacy.{$k}", ['email' => $email]) }}</p>
    @endforeach
</div>
@endsection
