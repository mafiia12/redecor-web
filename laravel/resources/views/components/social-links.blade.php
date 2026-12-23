@props(['names' => false])
{{-- Each network in its own colour, with its own mark in white. --}}
<ul @class(['social', 'social-named' => $names])>
    @foreach (['behance' => 'Behance', 'linkedin' => 'LinkedIn', 'facebook' => 'Facebook', 'instagram' => 'Instagram', 'tiktok' => 'TikTok'] as $key => $label)
        @if ($url = (\App\Models\Setting::get('social')[$key] ?? ''))
            <li><a class="on-{{ $key }}" href="{{ $url }}" target="_blank" rel="noopener me" aria-label="{{ $label }} {{ copy_text('footer.opens_new') }}" title="{{ $label }}"><span class="social-mark"><x-social-icon :name="$key" /></span>@if ($names)<span class="social-name" aria-hidden="true">{{ $label }}</span>@endif</a></li>
        @endif
    @endforeach
</ul>
