{{-- Login / register modals (legacy core module 042). Opened via $store.auth. --}}
<div id="ar-login-popup" class="ar-auth-popup" :class="{ 'is-open': $store.auth.view === 'login' }" x-cloak
     role="dialog" aria-modal="true" aria-labelledby="ar-login-title">
    <div class="ar-auth-overlay" @click="$store.auth.close()"></div>
    <div class="ar-auth-box" x-trap.noscroll="$store.auth.view === 'login'">
        <button type="button" class="ar-auth-close" @click="$store.auth.close()" aria-label="{{ __('auth.close') }}">×</button>
        <span class="ar-auth-kicker">{{ __('auth.kicker') }}</span>
        <h2 id="ar-login-title">{{ __('auth.login_title') }}</h2>
        <p>{{ __('auth.login_text') }}</p>
        @if (session('auth_status'))
            <div class="ar-auth-notice" role="status">{{ session('auth_status') }}</div>
        @endif
        @if ($errors->login->any())
            <div class="ar-auth-error" id="ar-login-error" role="alert">{{ $errors->login->first() }}</div>
        @endif
        <form id="loginform" method="post" action="{{ route('login') }}">
            @csrf
            <input type="hidden" name="redirect_to" value="{{ request()->fullUrl() }}">
            <p class="login-username">
                <label for="user_login">{{ __('auth.login_field') }}</label>
                <input type="text" name="log" id="user_login" autocomplete="username" value="{{ old('log') }}" required
                       @if ($errors->login->any()) aria-invalid="true" aria-describedby="ar-login-error" @endif>
            </p>
            <p class="login-password">
                <label for="user_pass">{{ __('auth.password_field') }}</label>
                <input type="password" name="pwd" id="user_pass" autocomplete="current-password" required
                       @if ($errors->login->any()) aria-invalid="true" aria-describedby="ar-login-error" @endif>
            </p>
            <p class="login-remember"><label><input name="rememberme" type="checkbox" value="forever"> {{ __('auth.remember') }}</label></p>
            <p class="login-submit"><input type="submit" id="wp-submit" class="button button-primary" value="{{ __('auth.login_submit') }}"></p>
        </form>
        <a href="{{ lroute('password.request') }}" class="ar-auth-forgot">{{ __('password_reset.forgot_link') }}</a>
        <a href="#" class="ar-auth-switch ar-open-register-popup" @click.prevent="$store.auth.open('register')">{{ __('auth.to_register') }}</a>
    </div>
</div>

<div id="ar-register-popup" class="ar-auth-popup" :class="{ 'is-open': $store.auth.view === 'register' }" x-cloak
     role="dialog" aria-modal="true" aria-labelledby="ar-register-title">
    <div class="ar-auth-overlay" @click="$store.auth.close()"></div>
    <div class="ar-auth-box" x-trap.noscroll="$store.auth.view === 'register'">
        <button type="button" class="ar-auth-close" @click="$store.auth.close()" aria-label="{{ __('auth.close') }}">×</button>
        <span class="ar-auth-kicker">{{ __('auth.kicker') }}</span>
        <h2 id="ar-register-title">{{ __('auth.register_title') }}</h2>
        <p>{{ __('auth.register_text') }}</p>
        @if ($errors->register->any())
            <div class="ar-auth-error" role="alert">{{ $errors->register->first() }}</div>
        @endif
        <x-site.register-form />
        <a href="#" class="ar-auth-switch ar-open-login-popup" @click.prevent="$store.auth.open('login')">{{ __('auth.to_login') }}</a>
    </div>
</div>
