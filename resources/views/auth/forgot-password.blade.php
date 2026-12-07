{{-- Forgotten password: request a reset link (App\Http\Controllers\Auth\PasswordResetController). --}}
<x-layouts.site :title="__('password_reset.request_title')" body-class="page page-register page-password-reset" noindex>
    <section class="ar-register-page">
        <div class="ar-auth-box ar-register-box">
            <span class="ar-auth-kicker">{{ __('auth.kicker') }}</span>
            <h1>{{ __('password_reset.request_title') }}</h1>
            <p>{{ __('password_reset.request_text') }}</p>
            @if (session('password_status'))
                <div class="ar-auth-notice" role="status">{{ session('password_status') }}</div>
            @endif
            <form method="post" action="{{ route('password.email') }}" class="ar-register-form" novalidate>
                @csrf
                <input type="hidden" name="locale" value="{{ app()->getLocale() }}">
                <label for="ar_reset_email">{{ __('auth.email') }}</label>
                <input type="email" name="email" id="ar_reset_email" value="{{ old('email') }}" autocomplete="email" maxlength="191" required
                       @error('email') aria-invalid="true" aria-describedby="ar_reset_email_error" @enderror>
                @error('email')
                    <div class="ar-auth-error" id="ar_reset_email_error" role="alert">{{ $message }}</div>
                @enderror
                <button type="submit">{{ __('password_reset.request_submit') }}</button>
            </form>
            <a href="{{ lroute('home', ['login' => 1]) }}" class="ar-auth-switch">{{ __('password_reset.back_to_login') }}</a>
        </div>
    </section>
</x-layouts.site>
