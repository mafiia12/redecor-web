{{-- The two boxes at the foot of the chef designer's sketch: plan a project, and message us. --}}
@php($about = $about ?? null)
<section class="plan" aria-labelledby="plan-title">
    <div class="plan-box plan-main">
        <x-logo class="logo plan-logo" />
        <div>
            <h2 id="plan-title" class="h-section">{{ copy_text('plan.title') }}</h2>
            <p>{{ copy_text('plan.text') }}</p>
            <a class="btn btn-light" href="{{ lroute('contact') }}">{{ copy_text('plan.button') }}</a>
        </div>
    </div>
    <div class="plan-box plan-message">
        <x-social-icon name="whatsapp" class="plan-wa" />
        <div>
            <h2 class="h-small">{{ copy_text('plan.whatsapp_title') }}</h2>
            <p>{{ copy_text('plan.whatsapp_text') }}</p>
            <a class="btn btn-ink" href="{{ \App\Support\SiteData::whatsapp(copy_text('whatsapp.hello')) }}" target="_blank" rel="noopener" data-hit="whatsapp">{{ copy_text('plan.whatsapp_button') }}<span class="sr-only"> {{ copy_text('footer.opens_new') }}</span></a>
        </div>
    </div>
</section>
