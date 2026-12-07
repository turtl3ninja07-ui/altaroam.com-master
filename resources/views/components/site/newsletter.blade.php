{{--
    Shared newsletter form (legacy [altaroam_newsletter] / block altaroam/newsletter).
    Posts to newsletter.store (field `email`), which flashes session('newsletter') = 'success'.

    <x-site.newsletter />                                   inline "✓ Η εγγραφή καταχωρήθηκε."
    <x-site.newsletter source="guide" success="toast" />    floating toast (homepage style)
    <x-site.newsletter :button="__('...')" class="extra-class" />
--}}
@props([
    'source' => 'site',
    'button' => null,
    'placeholder' => null,
    'success' => 'inline', // inline | toast | none
])
@php
    // Several forms can share a page (and the contact form also has an `email` field):
    // only the form that was submitted shows its error.
    $submitted = old('_form') === 'newsletter' && old('source') === $source;
    $done = session('newsletter') === 'success';
@endphp
<div class="ar-newsletter">
<form method="post" action="{{ route('newsletter.store') }}" {{ $attributes->merge(['class' => 'ar-newsletter-form']) }}>
    @csrf
    <input type="hidden" name="_form" value="newsletter">
    <input type="hidden" name="source" value="{{ $source }}">
    <input type="email" name="email" placeholder="{{ $placeholder ?? __('common.newsletter_placeholder') }}"
           value="{{ $submitted ? old('email') : '' }}" autocomplete="email" maxlength="191" required
           aria-label="{{ $placeholder ?? __('common.newsletter_placeholder') }}"
           @if ($submitted && $errors->has('email')) aria-invalid="true" @endif>
    <button type="submit">{{ $button ?? __('common.newsletter_submit') }}</button>
</form>
@if ($submitted && $errors->has('email'))
    <p class="ar-newsletter-error" role="alert">{{ __('newsletter.invalid') }}</p>
@endif
@if ($done && $success === 'inline')
    <p class="ar-newsletter-success" role="status">{{ __('common.newsletter_success') }}</p>
@elseif ($done && $success === 'toast')
    @once
        <div class="ar-newsletter-popup-success" role="status" x-data="{ show: true }" x-show="show"
             x-init="setTimeout(() => show = false, 6000)" x-transition.opacity.duration.400ms @click="show = false">
            {{ __('common.newsletter_thanks') }}
        </div>
    @endonce
@endif
</div>
