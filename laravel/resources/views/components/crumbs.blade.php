@props(['items'])
<nav class="crumbs" aria-label="{{ copy_text('nav.breadcrumb') }}">
    <ol>
        @foreach ($items as [$name, $url])
            <li>@if ($loop->last)<span aria-current="page">{{ $name }}</span>@else<a href="{{ $url }}">{{ $name }}</a>@endif</li>
        @endforeach
    </ol>
</nav>
