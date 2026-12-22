{{-- The two boxes at the foot of the chef designer's sketch: plan a project, and message us.
     Together with the footer they make one closing screen. --}}
<section class="plan" aria-labelledby="plan-title">
    <div class="plan-main">
        <h2 id="plan-title" class="plan-title">{{ copy_text('plan.title') }}</h2>
        <p class="lead">{{ copy_text('plan.text') }}</p>
        <a class="btn btn-brass btn-big" href="{{ lroute('contact') }}">{{ copy_text('plan.button') }}</a>
    </div>
    <div class="plan-message">
        <x-social-icon name="whatsapp" class="plan-wa" />
        <div>
            <h2 class="h-small">{{ copy_text('plan.whatsapp_title') }}</h2>
            <p>{{ copy_text('plan.whatsapp_text') }}</p>
        </div>
        <a class="plan-number" href="{{ \App\Support\SiteData::whatsapp(copy_text('whatsapp.hello')) }}" target="_blank" rel="noopener" data-hit="whatsapp"><bdi dir="ltr">{{ \App\Support\SiteData::whatsappLabel() }}</bdi><span>{{ copy_text('plan.whatsapp_button') }}</span><span class="sr-only">{{ copy_text('footer.opens_new') }}</span></a>
    </div>
</section>
