@props(['name'])
<svg {{ $attributes->merge(['viewBox' => '0 0 24 24', 'width' => 24, 'height' => 24, 'class' => 'icon']) }} fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="square" aria-hidden="true">
@switch($name)
@case('close')<path d="M5 5l14 14M19 5L5 19"/>@break
@case('down')<path d="M12 4v15M6 13.5l6 6 6-6"/>@break
@case('next')<path class="flip" d="M9 5l7 7-7 7"/>@break
@case('prev')<path class="flip" d="M15 5l-7 7 7 7"/>@break
@case('clients')<path d="M4 4h6v6H4zM14 4h6v6h-6zM4 14h6v6H4zM14 14h6v6h-6z"/>@break
@case('theme')<circle cx="12" cy="12" r="8"/><path fill="currentColor" stroke="none" d="M12 4a8 8 0 010 16z"/>@break
@case('search')<circle cx="10.5" cy="10.5" r="6.5"/><path d="M15.5 15.5L21 21"/>@break
@case('pin')<path d="M12 21s7-6.2 7-11.5A7 7 0 005 9.500C5 14.800 12 21 12 21z"/><circle cx="12" cy="9.500" r="2.400"/>@break
@case('up')<path d="M12 20V5M6 10.500l6-6 6 6"/>@break
@endswitch
</svg>
