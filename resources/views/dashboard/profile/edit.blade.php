@php use App\Support\Community\Img; @endphp
<x-dashboard.hub :title="__('dashboard.profile.title')" section="profile" :user="$user">
    <h1>{{ __('dashboard.profile.title') }}</h1>
    <p class="ar-dashboard-subtitle">{{ __('dashboard.profile.subtitle') }}</p>

    <form method="post" action="{{ route('dashboard.profile.update') }}" enctype="multipart/form-data" class="ar-route-form ar-profile-form">
        @csrf
        @method('PUT')

        <div class="ar-profile-photo">
            <img src="{{ Img::avatar($user, 180) }}" alt="{{ $user->display_name }}">
            <div>
                <label for="p-avatar">{{ __('dashboard.profile.photo') }}</label>
                <input id="p-avatar" type="file" name="avatar" accept="image/jpeg,image/png,image/webp">
                <small class="ar-help">{{ __('dashboard.form.image_rules') }}</small>
                @if ($user->avatar_media_id)
                    <label class="ar-check"><input type="checkbox" name="remove_avatar" value="1"> {{ __('dashboard.profile.remove_photo') }}</label>
                @endif
            </div>
        </div>

        <div class="ar-form-grid">
            <div class="ar-span-2">
                <label for="p-display">{{ __('dashboard.profile.display_name') }} *</label>
                <input id="p-display" type="text" name="display_name" value="{{ old('display_name', $user->display_name) }}" required maxlength="250">
            </div>
            <div><label for="p-first">{{ __('dashboard.profile.first_name') }}</label><input id="p-first" type="text" name="first_name" value="{{ old('first_name', $user->first_name) }}"></div>
            <div><label for="p-last">{{ __('dashboard.profile.last_name') }}</label><input id="p-last" type="text" name="last_name" value="{{ old('last_name', $user->last_name) }}"></div>
        </div>

        <label for="p-bio">{{ __('dashboard.profile.bio') }}</label>
        <textarea id="p-bio" name="bio" rows="5">{{ old('bio', $user->bio) }}</textarea>

        <div class="ar-form-grid">
            <div>
                <label for="p-email">{{ __('dashboard.profile.public_email') }}</label>
                <input id="p-email" type="email" name="public_email" value="{{ old('public_email', $user->public_email) }}" placeholder="name@email.com">
            </div>
            <div>
                <label for="p-locale">{{ __('dashboard.profile.locale') }}</label>
                <select id="p-locale" name="locale">
                    <option value="el" @selected(old('locale', $user->locale) === 'el')>Ελληνικά</option>
                    <option value="en" @selected(old('locale', $user->locale) === 'en')>English</option>
                </select>
            </div>
        </div>

        <h2 class="ar-form-subhead">{{ __('notifications.profile.heading') }}</h2>
        <input type="hidden" name="email_notifications" value="0">
        <label class="ar-check"><input type="checkbox" name="email_notifications" value="1" @checked(old('email_notifications', $user->email_notifications ?? true))> {{ __('notifications.profile.toggle') }}</label>

        <h2 class="ar-form-subhead">{{ __('dashboard.profile.socials') }}</h2>
        <div class="ar-form-grid">
            @foreach ($networks as $network)
                <div>
                    <label for="s-{{ $network }}">{{ __("dashboard.networks.{$network}") }}</label>
                    <input id="s-{{ $network }}" type="url" name="social[{{ $network }}]" value="{{ old("social.{$network}", $socials[$network] ?? '') }}" placeholder="https://...">
                </div>
            @endforeach
        </div>

        <button type="submit">{{ __('dashboard.profile.save') }}</button>
    </form>
</x-dashboard.hub>
