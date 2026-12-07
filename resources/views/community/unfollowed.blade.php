{{-- Landing page of the signed "stop following this region" link in region emails --}}
<x-layouts.site :title="__('community.unfollowed.title')" noindex>
    <div class="ar-generic-main">
        <div class="ar-constrained">
            <h1>{{ __('community.unfollowed.title') }}</h1>
            <p>{{ __('community.unfollowed.text', ['region' => $region->tr('name')]) }}</p>
            <p>{{ __('community.unfollowed.again') }}</p>
            <p>
                <a href="{{ route('dashboard.saved') }}">{{ __('community.mail.manage') }}</a>
                · <a href="{{ lroute('home') }}">{{ __('community.unfollowed.home') }}</a>
            </p>
        </div>
    </div>
</x-layouts.site>
