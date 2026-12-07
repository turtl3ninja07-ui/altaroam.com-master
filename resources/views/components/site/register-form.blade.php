<form method="post" action="{{ route('register.store') }}" class="ar-register-form">
    @csrf
    <label for="ar_reg_username">{{ __('auth.username') }}</label>
    <input type="text" name="username" id="ar_reg_username" @if ($errors->register->has('username')) aria-invalid="true" @endif value="{{ old('username') }}" autocomplete="username" maxlength="60" required>
    <label for="ar_reg_email">{{ __('auth.email') }}</label>
    <input type="email" name="email" id="ar_reg_email" @if ($errors->register->has('email')) aria-invalid="true" @endif value="{{ old('email') }}" autocomplete="email" required>
    <label for="ar_reg_password">{{ __('auth.password_field') }}</label>
    <input type="password" name="password" id="ar_reg_password" @if ($errors->register->has('password')) aria-invalid="true" @endif autocomplete="new-password" minlength="8" required>
    <label for="ar_reg_password_confirmation">{{ __('auth.password_confirm') }}</label>
    <input type="password" name="password_confirmation" id="ar_reg_password_confirmation" autocomplete="new-password" minlength="8" required>
    <button type="submit">{{ __('auth.register_submit') }}</button>
</form>
