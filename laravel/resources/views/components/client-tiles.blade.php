@props(['clients'])
<ul class="clients">
    @foreach ($clients as $client)
        @php($name = $client->displayName())
        <li class="client">
            @if ($client->logo)
                @php($img = $client->logo)
                @if ($client->url)<a href="{{ $client->url }}" target="_blank" rel="noopener nofollow" aria-label="{{ copy_text('clients.visit', ['name' => $name]) }}">@endif
                    <img src="{{ $img->url(480) }}" width="{{ $img->width }}" height="{{ $img->height }}" alt="{{ $name }}" loading="lazy" decoding="async">
                @if ($client->url)</a>@endif
            @else
                <span class="client-name">{{ $name }}</span>
            @endif
            @if (! $client->published)<span class="badge">{{ copy_text('project.preview_badge') }}</span>@endif
        </li>
    @endforeach
</ul>
