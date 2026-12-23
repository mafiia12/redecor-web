@php($image = $getRecord()?->image)
<x-dynamic-component :component="$getFieldWrapperView()" :field="$field">
    @if ($image)
        <div x-data="{ x: $wire.$entangle('{{ str($getStatePath())->beforeLast('.') }}.focal_x'), y: $wire.$entangle('{{ str($getStatePath())->beforeLast('.') }}.focal_y') }" dir="ltr">
            <button type="button" class="focal" aria-label="نقطة التركيز" @click="const r = $el.getBoundingClientRect(); if ($event.detail) { x = +(($event.clientX - r.left) / r.width).toFixed(3); y = +(($event.clientY - r.top) / r.height).toFixed(3) }">
                <img src="{{ $image->url(960) }}" alt="">
                <span :style="`left:${(x ?? .5) * 100}%;top:${(y ?? .5) * 100}%`"></span>
            </button>
        </div>
    @endif
</x-dynamic-component>
