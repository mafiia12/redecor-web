@props(['image', 'alt' => '', 'sizes' => '100vw', 'position' => '50% 50%', 'eager' => false, 'width' => 1600])
{{-- Width and height are always printed, so nothing on the page jumps while photos load. --}}
<img {{ $attributes->merge(['class' => 'photo']) }} src="{{ $image->url($width) }}" srcset="{{ $image->srcset() }}" sizes="{{ $sizes }}"
    width="{{ $image->width }}" height="{{ $image->height }}" alt="{{ $alt }}"
    style="background-color:{{ $image->color }};object-position:{{ $position }}" decoding="async"
    @if ($eager) fetchpriority="high" @else loading="lazy" @endif>
