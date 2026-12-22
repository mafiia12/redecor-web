@extends('layouts.site')
@php
    use App\Support\PhotoRows;
    use App\Support\SiteData;
    $cover = $model->cover();
    $galleries = array_filter(['render' => $model->gallery('render'), 'executed' => $model->gallery('executed')], fn ($g) => $g->isNotEmpty());
    $anchors = ['render' => 'design', 'executed' => 'execution'];
    $total = $model->photos->count();
    $subject = $model->t('title');
    $facts = array_filter([
        'sector' => $model->categories->map(fn ($c) => ['text' => $c->t('name'), 'url' => $c->url()])->all(),
        'type' => __("site.types.{$model->type}"),
        'location' => $model->place(),
        'scope' => $model->t('scope'),
        'services' => $model->services->map(fn ($s) => ['text' => $s->t('name'), 'url' => $s->url()])->all(),
        'client' => $model->client && ($model->client->published || \App\Support\Visibility::previewing()) ? $model->client->displayName() : $model->client_name,
        'year' => $model->year,
        'area' => $model->area_m2 ? number_format($model->area_m2).' '.copy_text('project.m2') : null,
        'stage' => $model->stage ? __("site.stages.{$model->stage}") : null,
    ]);
    [$ownFacts, $details] = \App\Support\Prose::factsAndText((string) $model->t('details'));
    $n = 0;
@endphp
@section('wa', copy_text('whatsapp.about', ['subject' => $subject.' '.$model->url()]))
@section('content')
<article class="case">
    <div class="wrap page-head">
        <x-crumbs :items="$seo->crumbs" />
        <h1 class="h-page">{{ $subject }} @if (! $model->published)<span class="badge">{{ copy_text('project.preview_badge') }}</span>@endif</h1>
        @if ($model->t('tagline'))<p class="lead">{{ $model->t('tagline') }}</p>@endif
    </div>
    @if ($cover)
        <figure class="case-cover"><x-photo :image="$cover->image" :alt="$cover->alt()" :position="$cover->position()" sizes="100vw" :eager="true" /></figure>
    @endif

    <div class="wrap case-body">
        <section class="facts" aria-labelledby="facts-title">
            <h2 class="sr-only" id="facts-title">{{ copy_text('project.facts') }}</h2>
            <dl>
                @foreach ($facts as $key => $value)
                    <div><dt>{{ copy_text("project.{$key}") }}</dt><dd>@if (is_array($value))@foreach ($value as $v)<a href="{{ $v['url'] }}">{{ $v['text'] }}</a>@if (! $loop->last)<br>@endif @endforeach @else{{ $value }}@endif</dd></div>
                @endforeach
                @foreach ($ownFacts as [$label, $value])<div><dt>{{ $label }}</dt><dd>{{ $value }}</dd></div>@endforeach
            </dl>
        </section>
        <div class="case-story">
            <h2 class="h-section">{{ copy_text('project.overview') }}</h2>
            @foreach (\App\Support\Prose::blocks((string) ($model->t('story') ?: $model->t('summary'))) as [$tag, $text])
                @if ($tag === 'h')<h3 class="h-small">{{ $text }}</h3>@else<p class="lead">{{ $text }}</p>@endif
            @endforeach
            @foreach (\App\Support\Prose::blocks($details) as [$tag, $text])
                @if ($tag === 'h')<h3 class="h-small">{{ $text }}</h3>@else<p>{{ $text }}</p>@endif
            @endforeach
            @if ($model->highlights)
                <h3 class="h-small">{{ copy_text('project.contribution') }}</h3>
                <ul class="did">
                    @foreach ($model->highlights as $h)
                        @php($l = app()->getLocale())
                        <li><strong>{{ $h["title_{$l}"] ?? '' ?: $h['title_en'] ?? '' }}</strong> {{ $h["text_{$l}"] ?? '' ?: $h['text_en'] ?? '' }}</li>
                    @endforeach
                </ul>
            @endif
        </div>
    </div>

    @if (count($galleries) === 2)
        <nav class="wrap jump" aria-label="{{ copy_text('project.jump') }}">
            <div class="arch">
                @foreach ($galleries as $kind => $photos)
                    @php($first = $photos->first(fn ($p) => ! $p->is_cover) ?? $photos->first())
                    <a @class(['arch-half', 'arch-start' => $loop->first, 'arch-end' => $loop->last]) href="#{{ $anchors[$kind] }}">
                        <span class="arch-frame"><x-photo :image="$first->image" :position="$first->position()" sizes="(min-width: 900px) 30vw, 50vw" :width="640" /></span>
                        <span class="arch-label"><strong>{{ copy_text("project.{$kind}") }}</strong> <span>{{ SiteData::countLabel('project.photos', $photos->count()) }}</span></span>
                    </a>
                @endforeach
            </div>
        </nav>
    @endif

    @foreach ($galleries as $kind => $photos)
        <section class="wrap gallery" id="{{ $anchors[$kind] }}" aria-labelledby="{{ $kind }}-title">
            <div class="head">
                <h2 class="h-section" id="{{ $kind }}-title">{{ copy_text("project.{$kind}") }}</h2>
                <p>{{ copy_text("project.{$kind}_text") }}</p>
            </div>
            @foreach (PhotoRows::make($photos) as $row)
                <div class="row">
                    @foreach ($row as $photo)
                        @php($n++)
                        <a class="shot" href="{{ $photo->image->url(3000) }}" data-shot data-caption="{{ $photo->t('caption') }}" style="--a:{{ round($photo->image->aspect(), 4) }}" aria-label="{{ copy_text('project.open_photo', ['i' => $n, 'n' => $total]) }}@if ($photo->alt()), {{ $photo->alt() }}@endif">
                            <x-photo :image="$photo->image" :alt="$photo->alt()" sizes="(min-width: 700px) {{ (int) round(92 * $photo->image->aspect() / max(1, collect($row)->sum(fn ($p) => $p->image->aspect()))) }}vw, 100vw" :width="1280" />
                        </a>
                    @endforeach
                </div>
            @endforeach
        </section>
    @endforeach

    <div class="wrap ask">
        <p class="h-small">{{ copy_text('project.ask_title') }}</p>
        <a class="btn btn-ink" href="{{ lroute('contact', ['project' => $model->slug]) }}">{{ copy_text('project.ask') }}</a>
    </div>
</article>

@if ($related->isNotEmpty())
<section class="wrap related" aria-labelledby="related-title">
    <div class="head"><h2 class="h-section" id="related-title">{{ copy_text('project.related') }}</h2>@if ($primary)<a class="link" href="{{ $primary->url() }}">{{ $primary->t('name') }}</a>@endif</div>
    <div class="grid">@foreach ($related as $p)<x-project-tile :project="$p" />@endforeach</div>
</section>
@endif

@if ($next)
@php($nc = $next->cover())
<nav class="next" aria-label="{{ copy_text('project.next') }}">
    <a class="next-link" href="{{ $next->url() }}" rel="next">
        @if ($nc)<x-photo :image="$nc->image" :position="$nc->position()" sizes="100vw" />@endif
        <span class="next-text"><span>{{ copy_text('project.next') }}</span><strong class="h-section">{{ $next->t('title') }}</strong></span>
    </a>
    @if ($previous)<a class="previous" href="{{ $previous->url() }}" rel="prev"><x-glyph name="prev" width="20" height="20" /><span class="sr-only">{{ copy_text('project.previous') }}: </span>{{ $previous->t('title') }}</a>@endif
</nav>
@endif

@push('end')
<dialog class="lightbox" id="lightbox" aria-label="{{ copy_text('lightbox.label') }}">
    <p class="lb-count" id="lb-count" aria-live="polite" data-text="{{ copy_text('lightbox.count') }}"></p>
    <button type="button" class="lb-close" data-lb="close" aria-label="{{ copy_text('lightbox.close') }}"><x-glyph name="close" /></button>
    <button type="button" class="lb-prev" data-lb="prev" aria-label="{{ copy_text('lightbox.prev') }}"><x-glyph name="prev" /></button>
    <button type="button" class="lb-next" data-lb="next" aria-label="{{ copy_text('lightbox.next') }}"><x-glyph name="next" /></button>
    <figure><img id="lb-img" alt=""><figcaption id="lb-cap"></figcaption></figure>
</dialog>
@endpush
@endsection
