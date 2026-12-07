{{-- Landing page of the signed one-click unsubscribe link in activity emails --}}
<x-layouts.site :title="__('notifications.unsubscribed.title')" noindex>
    <div class="ar-generic-main">
        <div class="ar-constrained">
            <h1>{{ __('notifications.unsubscribed.title') }}</h1>
            <p>{{ __('notifications.unsubscribed.text', ['email' => $user->email]) }}</p>
            <p>{{ __('notifications.unsubscribed.again') }}</p>
            <p>
                <a href="{{ route('dashboard.profile.edit') }}">{{ __('notifications.manage') }}</a>
                · <a href="{{ lroute('home') }}">{{ __('notifications.unsubscribed.home') }}</a>
            </p>
        </div>
    </div>
</x-layouts.site>
