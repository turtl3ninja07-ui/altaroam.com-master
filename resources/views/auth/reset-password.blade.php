{{-- Reset link target: choose a new password (App\Http\Controllers\Auth\PasswordResetController). --}}
<x-layouts.site :title="__('password_reset.reset_title')" body-class="page page-register page-password-reset" noindex>
    <section class="ar-register-page">
        <div class="ar-auth-box ar-register-box">
            <span class="ar-auth-kicker">{{ __('auth.kicker') }}</span>
            <h1>{{ __('password_reset.reset_title') }}</h1>
            <p>{{ __('password_reset.reset_text') }}</p>
            @if ($errors->any())
                <div class="ar-auth-error" id="ar_reset_errors" role="alert">
                    @foreach ($errors->all() as $message)<div>{{ $message }}</div>@endforeach
                </div>
            @endif
            <form method="post" action="{{ route('password.update') }}" class="ar-register-form">
                @csrf
                <input type="hidden" name="locale" value="{{ app()->getLocale() }}">
                <input type="hidden" name="token" value="{{ $token }}">
                <label for="ar_reset_email">{{ __('auth.email') }}</label>
                <input type="email" name="email" id="ar_reset_email" value="{{ old('email', $email) }}" autocomplete="email" maxlength="191" required
                       @error('email') aria-invalid="true" aria-describedby="ar_reset_errors" @enderror>
                <label for="ar_reset_password">{{ __('password_reset.new_password') }}</label>
                <input type="password" name="password" id="ar_reset_password" autocomplete="new-password" minlength="8" required
                       @error('password') aria-invalid="true" aria-describedby="ar_reset_errors" @enderror>
                <label for="ar_reset_password_confirmation">{{ __('auth.password_confirm') }}</label>
                <input type="password" name="password_confirmation" id="ar_reset_password_confirmation" autocomplete="new-password" minlength="8" required>
                <button type="submit">{{ __('password_reset.reset_submit') }}</button>
            </form>
        </div>
    </section>
</x-layouts.site>
