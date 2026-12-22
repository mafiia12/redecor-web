<ul class="social">
    @foreach (['behance' => 'Behance', 'linkedin' => 'LinkedIn', 'facebook' => 'Facebook', 'instagram' => 'Instagram', 'tiktok' => 'TikTok'] as $key => $label)
        @if ($url = (\App\Models\Setting::get('social')[$key] ?? ''))
            <li><a href="{{ $url }}" target="_blank" rel="noopener me" aria-label="{{ $label }} {{ copy_text('footer.opens_new') }}" title="{{ $label }}"><x-social-icon :name="$key" /></a></li>
        @endif
    @endforeach
</ul>
