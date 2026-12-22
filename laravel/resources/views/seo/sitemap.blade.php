{!! '<?xml version="1.0" encoding="UTF-8"?>' !!}
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:xhtml="http://www.w3.org/1999/xhtml" xmlns:image="http://www.google.com/schemas/sitemap-image/1.1">
@foreach ($pages as [$name, $params, $updated, $images])
@foreach (['en', 'ar'] as $lang)
<url>
<loc>{{ lroute($name, $params, $lang) }}</loc>
@if ($updated)<lastmod>{{ $updated->toAtomString() }}</lastmod>
@endif
<xhtml:link rel="alternate" hreflang="en" href="{{ lroute($name, $params, 'en') }}"/>
<xhtml:link rel="alternate" hreflang="ar" href="{{ lroute($name, $params, 'ar') }}"/>
<xhtml:link rel="alternate" hreflang="x-default" href="{{ lroute($name, $params, 'en') }}"/>
@foreach ($images as $image)<image:image><image:loc>{{ $image }}</image:loc></image:image>
@endforeach
</url>
@endforeach
@endforeach
</urlset>
