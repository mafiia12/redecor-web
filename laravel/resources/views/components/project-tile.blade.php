@props(['project', 'sizes' => '(min-width: 1680px) 496px, (min-width: 900px) 30vw, (min-width: 600px) 46vw, 92vw', 'eager' => false, 'heading' => 'h3'])
@php($cover = $project->cover())
<article {{ $attributes->merge(['class' => 'tile']) }}>
    <a class="tile-link" href="{{ $project->url() }}">
        <span class="tile-frame">
            <x-photo :image="$cover->image" :alt="$cover->alt()" :position="$cover->position()" :sizes="$sizes" :eager="$eager" :width="960" />
            @if (! $project->published)<span class="badge">{{ copy_text('project.preview_badge') }}</span>@endif
        </span>
        <{{ $heading }} class="tile-title">{{ $project->t('title') }}</{{ $heading }}>
        <span class="tile-meta">{{ comma([__('site.types.'.$project->type), $project->place()]) }}</span>
        <span class="tile-more" aria-hidden="true">{{ copy_text('projects.open') }}</span>
    </a>
</article>
