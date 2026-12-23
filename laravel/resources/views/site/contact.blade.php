@extends('layouts.site')
@php
    use App\Support\SiteData;
    $c = config('redecor');
    $done = session('enquiry_done');
    $old = fn (string $k, $d = '') => old($k, $d);
    $err = fn (string $k) => $errors->first($k);
    $filesErr = $errors->first('files') ?: collect($errors->get('files.*'))->flatten()->first();
    $hint = copy_text('form.files_hint', ['files' => $c['attachments']['max_files'], 'mb' => $c['attachments']['max_file_mb'], 'total' => $c['attachments']['max_total_mb']]);
@endphp
@section('content')
<div class="wrap page-head">
    <x-crumbs :items="$seo->crumbs" />
    <h1 class="h-page">{{ copy_text('contact.title') }}</h1>
    <p class="lead">{{ copy_text('contact.intro') }}</p>
</div>
<div class="wrap contact">
    <div class="contact-form" id="form">
        <div class="sent" id="sent" tabindex="-1" @if (! $done) hidden @endif>
            <h2 class="h-section" data-title>{{ $done['title'] ?? '' }}</h2>
            <p class="lead" data-text>{{ $done['text'] ?? '' }}</p>
            <a class="btn btn-line" href="{{ lroute('contact') }}">{{ copy_text('form.again') }}</a>
        </div>
        <form method="post" action="{{ lroute('contact.store') }}" enctype="multipart/form-data" id="enquiry" novalidate @if ($done) hidden @endif
            data-sending="{{ copy_text('form.sending') }}" data-network="{{ copy_text('form.errors.network') }}" data-expired="{{ copy_text('form.errors.expired') }}" data-too-many="{{ copy_text('form.errors.too_many') }}" data-too-big="{{ copy_text('form.errors.files_total', ['mb' => $c['attachments']['max_total_mb']]) }}"
            data-max-total="{{ $c['attachments']['max_total_mb'] }}">
            @csrf
            <p class="form-error" id="e-form" role="alert" @if (! $errors->any()) hidden @endif data-summary="{{ copy_text('form.error_summary') }}">{{ $err('form') ?: ($errors->any() ? copy_text('form.error_summary') : '') }}</p>
            @if ($about)<p class="about-project">{{ copy_text('form.about') }} <strong>{{ $about->t('title') }}</strong></p>@endif

            <div class="fields">
                <x-field name="name" :label="copy_text('form.name')" required autocomplete="name" maxlength="120" :error="$err('name')" />
                <x-field name="phone" type="tel" :label="copy_text('form.phone')" required autocomplete="tel" maxlength="40" dir="ltr" inputmode="tel" :error="$err('phone')" />
                <x-field name="email" type="email" :label="copy_text('form.email')" autocomplete="email" maxlength="200" dir="ltr" :error="$err('email')" />
                <x-field name="company" :label="copy_text('form.company')" autocomplete="organization" maxlength="160" :error="$err('company')" />

                <div class="field"><label for="f-service">{{ copy_text('form.service') }} <span class="req" aria-hidden="true">*</span></label>
                    <select id="f-service" name="service" required aria-describedby="e-service" @if ($err('service')) aria-invalid="true" @endif><option value="">{{ copy_text('form.select') }}</option>@foreach ($c['enquiry']['services'] as $s)<option value="{{ $s }}" @selected($old('service', $chosenService) === $s)>{{ copy_text("form.services.{$s}") }}</option>@endforeach</select>
                    <p class="err" id="e-service">{{ $err('service') }}</p></div>
                <div class="field"><label for="f-country">{{ copy_text('form.country') }} <span class="req" aria-hidden="true">*</span></label>
                    <select id="f-country" name="country" required aria-describedby="e-country" @if ($err('country')) aria-invalid="true" @endif><option value="">{{ copy_text('form.select') }}</option>@foreach ($c['countries'] as $s)<option value="{{ $s }}" @selected($old('country', $about?->country) === $s)>{{ __("site.countries.{$s}") }}</option>@endforeach</select>
                    <p class="err" id="e-country">{{ $err('country') }}</p></div>
                <div class="field"><label for="f-project_type">{{ copy_text('form.type') }} <small>{{ copy_text('form.optional') }}</small></label>
                    <select id="f-project_type" name="project_type"><option value="">{{ copy_text('form.select') }}</option>@foreach ($c['types'] as $s)<option value="{{ $s }}" @selected($old('project_type', $about?->type) === $s)>{{ __("site.types.{$s}") }}</option>@endforeach</select></div>
                <x-field name="area_m2" :label="copy_text('form.area')" inputmode="decimal" dir="ltr" maxlength="12" :error="$err('area_m2')" />

                <div class="field wide"><label for="f-message">{{ copy_text('form.message') }} <small>{{ copy_text('form.optional') }}</small></label>
                    <textarea id="f-message" name="message" rows="5" maxlength="4000" aria-describedby="h-message e-message">{{ $old('message', $about ? copy_text('whatsapp.about', ['subject' => $about->t('title')]) : '') }}</textarea>
                    <p class="hint" id="h-message">{{ copy_text('form.message_hint') }}</p><p class="err" id="e-message">{{ $err('message') }}</p></div>

                <div class="field wide"><span class="label" id="l-files">{{ copy_text('form.files') }} <small>{{ copy_text('form.optional') }}</small></span>
                    <label class="btn btn-line file-btn">{{ copy_text('form.files_add') }}<input class="sr-only" type="file" id="f-files" name="files[]" multiple aria-labelledby="l-files" aria-describedby="h-files e-files" accept=".pdf,.dwg,.dxf,.xlsx,.xls,.docx,.jpg,.jpeg,.png,.zip"></label>
                    <ul class="files" id="file-list" data-remove="{{ copy_text('form.files_remove') }}"></ul>
                    <p class="hint" id="h-files">{{ $hint }}</p><p class="err" id="e-files">{{ $filesErr }}</p></div>

                <fieldset class="field wide"><legend>{{ copy_text('form.method') }}</legend>
                    <div class="choices">@foreach ($c['enquiry']['methods'] as $m)<label><input type="radio" name="contact_method" value="{{ $m }}" @checked($old('contact_method', 'whatsapp') === $m)><span>{{ copy_text("form.methods.{$m}") }}</span></label>@endforeach</div></fieldset>

                <div class="field wide consent"><label><input type="checkbox" name="consent" value="1" required aria-describedby="e-consent" @checked($old('consent'))> <span>{{ copy_text('form.consent') }} <a href="{{ lroute('privacy') }}">{{ copy_text('form.privacy') }}</a></span></label><p class="err" id="e-consent">{{ $err('consent') }}</p></div>
            </div>
            <div class="trap" aria-hidden="true"><label>Website <input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>
            <input type="hidden" name="started_at" value="{{ now()->getTimestampMs() }}">
            <input type="hidden" name="source_page" value="{{ $about ? parse_url($about->url(), PHP_URL_PATH) : '/'.request()->path() }}">
            <button class="btn btn-ink btn-big" id="send">{{ copy_text('form.send') }}</button>
        </form>
    </div>

    <aside class="contact-side">
        @if ($p = SiteData::slot('contact-hero'))<x-photo :image="$p->image" :alt="$p->alt()" :position="$p->position()" sizes="(min-width: 900px) 33vw, 100vw" :width="960" />@endif
        <a class="wa-box" href="{{ SiteData::whatsapp($about ? copy_text('whatsapp.about', ['subject' => $about->t('title')]) : copy_text('whatsapp.hello')) }}" target="_blank" rel="noopener" data-hit="whatsapp">
            <x-social-icon name="whatsapp" width="34" height="34" /><span><strong>{{ copy_text('whatsapp.button') }}</strong><span class="sr-only"> {{ copy_text('footer.opens_new') }}</span></span></a>
        @foreach (SiteData::offices() as $o)
            <section class="office">
                <h2 class="h-small">{{ comma([copy_text('contact.office'), __("site.countries.{$o->country}")]) }}</h2>
                <dl>
                    @if ($o->field('address'))<div><dt>{{ copy_text('contact.address') }}</dt><dd class="pre">{{ $o->field('address') }}</dd></div>@endif
                    @if ($o->field('phone'))<div><dt>{{ copy_text('contact.phone') }}</dt><dd><a href="tel:{{ preg_replace('/\s+/', '', $o->field('phone')) }}" dir="ltr" data-hit="phone">{{ $o->field('phone') }}</a></dd></div>@endif
                    @if ($o->field('email'))<div><dt>{{ copy_text('contact.email') }}</dt><dd><a href="mailto:{{ $o->field('email') }}" data-hit="email">{{ $o->field('email') }}</a></dd></div>@endif
                    @if ($o->field('hours'))<div><dt>{{ copy_text('contact.hours') }}</dt><dd>{{ $o->field('hours') }}</dd></div>@endif
                </dl>
                @if ($o->field('maps_url'))<a class="link" href="{{ $o->field('maps_url') }}" target="_blank" rel="noopener">{{ copy_text('contact.maps') }}<span class="sr-only"> {{ copy_text('footer.opens_new') }}</span></a>@endif
            </section>
        @endforeach
        <x-social-links />
    </aside>
</div>
@endsection
