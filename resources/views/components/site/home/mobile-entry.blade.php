{{-- Homepage-only mobile welcome / PWA install overlay (legacy plugin altaroam-mobile-entry 2.0.0).
     Behaviour lives in resources/js/site/mobile-entry.js (Alpine.data('mobileEntry')). --}}
@php
    $labels = collect(['install', 'preparing', 'dismissed', 'failed', 'not_ready'])
        ->mapWithKeys(fn ($key) => [$key => __("home.entry.{$key}")]);
@endphp
<div id="altaroam-mobile-entry" class="ar-entry" :class="{ 'is-visible': visible }" :aria-hidden="(!visible).toString()" aria-hidden="true"
     x-data="mobileEntry({{ Js::from(['dismissKey' => 'altaroam_mobile_entry_hidden_v2', 'appUrl' => config('altaroam.app_url'), 'labels' => $labels]) }})"
     @keydown.escape.window="visible && close()">
    <div class="ar-entry__backdrop"></div>
    <section class="ar-entry__panel" role="dialog" aria-modal="true" aria-labelledby="ar-entry-title">
        <div class="ar-entry__brand">
            <div class="ar-entry__mountain" aria-hidden="true">▲</div>
            <div>
                <strong>{{ __('home.entry.brand') }}</strong>
                <span>{{ __('home.entry.tagline') }}</span>
            </div>
        </div>

        <div class="ar-entry__app-icon" aria-hidden="true">
            <span>▲</span>
        </div>

        <h1 id="ar-entry-title">{{ __('home.entry.title') }}</h1>
        <p class="ar-entry__lead">{{ __('home.entry.lead') }}</p>

        <div class="ar-entry__actions">
            <button type="button" class="ar-entry__button ar-entry__button--primary" :class="{ 'is-ready': ready }" data-ar-install @click="install()">
                <span class="ar-entry__button-icon">↓</span>
                <span data-ar-install-label x-text="label">{{ __('home.entry.install') }}</span>
            </button>

            <button type="button" class="ar-entry__button ar-entry__button--secondary" data-ar-continue @click="continueToSite()">
                <span class="ar-entry__button-icon">◎</span>
                <span>{{ __('home.entry.continue') }}</span>
            </button>
        </div>

        <p class="ar-entry__status" data-ar-status :hidden="!status" x-text="status" hidden></p>

        <label class="ar-entry__remember">
            <input type="checkbox" data-ar-never-show x-model="neverShow">
            <span>{{ __('home.entry.never_show') }}</span>
        </label>

        <div class="ar-entry__ios-help" data-ar-ios-help :hidden="!iosHelp" hidden>
            <button type="button" class="ar-entry__ios-close" data-ar-ios-close aria-label="{{ __('home.entry.close') }}" @click="iosHelp = false">×</button>
            <strong>{{ __('home.entry.ios_title') }}</strong>
            <p>{{ __('home.entry.ios_text') }}</p>
        </div>
    </section>
</div>
