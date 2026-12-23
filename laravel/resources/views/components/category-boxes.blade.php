@props(['current' => null, 'heading' => 'h2'])
{{-- The four boxes from the chef designer's sketch. --}}
<ul class="cats">
    @foreach (\App\Support\SiteData::categories() as $c)
        @php($img = \App\Support\SiteData::categoryImage($c))
        <li>
            <a @class(['cat', 'is-current' => $current?->id === $c->id, 'no-photo' => ! $img]) href="{{ $c->url() }}" @if ($current?->id === $c->id) aria-current="page" @endif>
                <span class="cat-frame">@if ($img)<x-photo :image="$img" sizes="(min-width: 1680px) 366px, (min-width: 900px) 22vw, 46vw" :width="640" />@endif</span>
                <{{ $heading }} class="cat-name">{{ $c->t('name') }}</{{ $heading }}>
                @if ($c->visible_count)<span class="cat-count">{{ \App\Support\SiteData::countLabel('projects.count', $c->visible_count) }}</span>@endif
            </a>
        </li>
    @endforeach
</ul>
