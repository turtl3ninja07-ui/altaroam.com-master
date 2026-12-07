{{-- Contact — port of legacy [altaroam_contact_wow] (altaroam-core pages/028).
     WPForms form 663 is replaced by a native form posting to contact.store (honeypot field `website`). --}}
@php
    $lines = fn (string $text) => nl2br(e($text), false);
    $cardImages = [
        '2026/05/695138332_1612386473197263_2160659511965174848_n.webp',
        '2026/04/alexandros-giannakakis-jCP0S8XxUbU-unsplash-scaled.webp',
        '2026/05/Zagori_Astraka_refuge.jpg',
        '2026/04/solo-traveler.webp',
    ];
    $sent = session('contact') === 'sent';
    // Only errors of this form (the newsletter form shares the `email` field name)
    $formErrors = old('_form') === 'contact' ? $errors : new \Illuminate\Support\ViewErrorBag;
    $fields = [
        'name' => ['type' => 'text', 'required' => true, 'autocomplete' => 'name', 'max' => 255],
        'email' => ['type' => 'email', 'required' => true, 'autocomplete' => 'email', 'max' => 191],
        'subject' => ['type' => 'text', 'required' => false, 'autocomplete' => 'off', 'max' => 255],
    ];
@endphp
<x-layouts.site :title="__('pages.contact.meta_title')" :description="__('pages.contact.meta_description')"
                body-class="page page-id-2916 page-contact">
    <div class="ar-contact">

        <section class="ar-contact-hero" style="--ar-bg-image:url('{{ asset('images/site/65544.webp') }}')">
            <div class="ar-contact-inner">
                <p class="ar-contact-kicker">{{ __('pages.contact.kicker') }}</p>
                <h1>{{ __('pages.contact.hero_title') }}<span>.</span></h1>
                <p class="ar-contact-hero-copy">{{ __('pages.contact.hero_text') }}</p>

                <div class="ar-contact-links">
                    @foreach (__('pages.contact.links') as $link)
                        <div class="ar-contact-link">
                            <div class="ar-contact-icon">{{ $link['icon'] }}</div>
                            <div><strong>{{ $link['title'] }}</strong><span>{{ $link['text'] }}</span></div>
                        </div>
                    @endforeach
                </div>
            </div>
        </section>

        <section class="ar-contact-section">
            <div class="ar-contact-inner">
                <div class="ar-contact-center">
                    <p class="ar-contact-kicker">{{ __('pages.contact.cards_kicker') }}</p>
                </div>

                <div class="ar-contact-card-grid">
                    @foreach (__('pages.contact.cards') as $i => $card)
                        <div class="ar-contact-card" style="--ar-bg-image:url('{{ asset('images/site/'.basename($cardImages[$i])) }}')">
                            <p class="ar-contact-card-icon">{{ $card['icon'] }}</p>
                            <h3 aria-level="2">{{ $card['title'] }}</h3>
                            <p>{{ $card['text'] }}</p>
                        </div>
                    @endforeach
                </div>
            </div>
        </section>

        <section class="ar-contact-section ar-contact-form-section" id="contact-form"
                 @if ($sent || $formErrors->any()) x-data x-init="$el.scrollIntoView()" @endif
                 style="--ar-bg-image:url('{{ asset('images/site/contact-cta.webp') }}')">
            <div class="ar-contact-inner ar-contact-form-grid">
                <div>
                    <p class="ar-contact-kicker">{{ __('pages.contact.form_kicker') }}</p>
                    <h2 class="ar-contact-big-title">{!! $lines(__('pages.contact.form_title')) !!}<span>;</span></h2>
                    <p>{{ __('pages.contact.form_text') }}</p>
                </div>

                <div class="ar-contact-form-box">
                    @if ($sent)
                        <div class="ar-contact-confirmation" role="status">{{ __('pages.contact.sent') }}</div>
                    @else
                        <form method="post" action="{{ route('contact.store') }}" class="ar-contact-form" novalidate
                              x-data="{ sending: false }" @submit="sending = true">
                            @csrf
                            <input type="hidden" name="_form" value="contact">

                            @if ($formErrors->any())
                                <div class="ar-contact-errors" role="alert">{{ __('pages.contact.errors_intro') }}</div>
                            @endif

                            @foreach ($fields as $field => $cfg)
                                <div @class(['ar-contact-field', 'has-error' => $formErrors->has($field)])>
                                    <label for="ar-contact-{{ $field }}">
                                        {{ __("pages.contact.field_{$field}") }}
                                        @if ($cfg['required'])<span class="ar-contact-required" aria-hidden="true">*</span>@endif
                                    </label>
                                    <input type="{{ $cfg['type'] }}" id="ar-contact-{{ $field }}" name="{{ $field }}" value="{{ old($field) }}"
                                           maxlength="{{ $cfg['max'] }}" autocomplete="{{ $cfg['autocomplete'] }}"
                                           @if ($cfg['required']) required @endif
                                           @if ($formErrors->has($field)) aria-invalid="true" aria-describedby="ar-contact-{{ $field }}-error" @endif>
                                    @if ($formErrors->has($field))
                                        <p class="ar-contact-error" id="ar-contact-{{ $field }}-error">{{ __("pages.contact.error_{$field}") }}</p>
                                    @endif
                                </div>
                            @endforeach

                            {{-- Honeypot: hidden from people, bots fill it in --}}
                            <div class="ar-contact-hp" aria-hidden="true">
                                <label for="ar-contact-website">{{ __('pages.contact.field_website') }}</label>
                                <input type="text" id="ar-contact-website" name="website" value="" tabindex="-1" autocomplete="off">
                            </div>

                            <div @class(['ar-contact-field', 'has-error' => $formErrors->has('message')])>
                                <label for="ar-contact-message">
                                    {{ __('pages.contact.field_message') }} <span class="ar-contact-required" aria-hidden="true">*</span>
                                </label>
                                <textarea id="ar-contact-message" name="message" maxlength="5000" required
                                          @if ($formErrors->has('message')) aria-invalid="true" aria-describedby="ar-contact-message-error" @endif>{{ old('message') }}</textarea>
                                @if ($formErrors->has('message'))
                                    <p class="ar-contact-error" id="ar-contact-message-error">{{ __('pages.contact.error_message') }}</p>
                                @endif
                            </div>

                            <div class="ar-contact-submit">
                                <button type="submit" :disabled="sending"
                                        x-text="sending ? @js(__('pages.contact.sending')) : @js(__('pages.contact.submit'))">{{ __('pages.contact.submit') }}</button>
                            </div>
                        </form>
                    @endif
                </div>

                <div class="ar-contact-side">
                    <p class="ar-contact-kicker">{{ __('pages.contact.side_kicker') }}</p>

                    <div class="ar-contact-side-item">
                        <strong>{{ __('pages.contact.side_email') }}</strong>
                        <span>Contact@altaroam.com</span>
                    </div>

                    <p>{{ __('pages.contact.side_text') }}</p>
                </div>
            </div>
        </section>

        <section class="ar-contact-final" style="--ar-bg-image:url('{{ asset('images/site/fabio-comparelli-JYjZDhUjaPU-unsplash-1.jpg') }}')">
            <div class="ar-contact-inner">
                <p class="ar-contact-kicker">{{ __('pages.contact.final_kicker') }}</p>
                <h2>{!! $lines(__('pages.contact.final_title')) !!} <span>AltaRoam.</span></h2>
                <a class="ar-contact-btn ar-contact-btn-primary" href="{{ lroute('routes.index') }}">{{ __('pages.contact.final_cta') }}</a>
            </div>
        </section>

    </div>
</x-layouts.site>
