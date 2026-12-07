{{-- /register — proper page for the broken legacy [altaroam_register] shortcode (page 3082). Reuses the popup's form. --}}
<x-layouts.site :title="__('pages.register.meta_title')" body-class="page page-id-3082 page-register" noindex>
    {{-- The layout re-opens the register popup when the register bag has errors; on this page the
         errors are shown inline instead, so close it again right after it opens. --}}
    <section class="ar-register-page" @if ($errors->register->any()) x-data x-init="$nextTick(() => $store.auth.close())" @endif>
        <div class="ar-auth-box ar-register-box">
            <span class="ar-auth-kicker">{{ __('pages.register.kicker') }}</span>
            <h1>{{ __('pages.register.title') }}</h1>
            <p>{{ __('pages.register.text') }}</p>
            @if ($errors->register->any())
                <div class="ar-auth-error" role="alert">{{ $errors->register->first() }}</div>
            @endif
            <x-site.register-form />
            <a href="#" class="ar-auth-switch ar-open-login-popup" @click.prevent="$store.auth.open('login')">{{ __('pages.register.to_login') }}</a>
        </div>
    </section>
</x-layouts.site>
