{{-- "Local partners" block (App\View\Components\Partners\Local). variant: panel (refuge/event pages), section (route page), wide (region pages) --}}
<section id="local-partners" @class([
    'ar-local-partners',
    'is-wide' => $variant === 'wide',
    'ar-v3-section' => $variant === 'section',
    'alt-refuge-panel' => $variant === 'panel',
]) aria-labelledby="local-partners-title">
    <div class="ar-local-partners-head">
        <h2 id="local-partners-title" @class(['alt-refuge-heading' => $variant === 'panel'])>{{ __('partners.local_title') }}</h2>
        <a href="{{ lroute('partners.index') }}">{{ __('partners.all') }} →</a>
    </div>
    <div class="ar-partner-grid">
        @foreach ($partners as $partner)
            @include('partners.partials.card', ['partner' => $partner, 'full' => false])
        @endforeach
    </div>
    <p class="ar-local-partners-note">{{ __('partners.local_note') }} <a href="{{ lroute('partners.become') }}">{{ __('partners.become.cta') }}</a></p>
</section>
