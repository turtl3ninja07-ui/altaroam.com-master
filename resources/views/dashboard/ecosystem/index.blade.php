@php use App\Support\Community\Img; @endphp
<x-dashboard.eco-shell :title="__('dashboard.eco.title')" :profiles="$allProfiles" :is-platform="$isPlatform" :status="$status">
    <div class="ar-section-head">
        <div>
            <span class="ar-kicker">AltaRoam EcoSystem</span>
            <h1>{{ __('dashboard.eco.title') }}</h1>
            <p class="ar-dashboard-subtitle">{{ __('dashboard.eco.subtitle') }}</p>
        </div>
        @if ($isPlatform)
            <a class="ar-hero-cta" href="{{ route('ecosystem.dashboard.create') }}">+ {{ __('dashboard.eco.new_profile') }}</a>
        @endif
    </div>

    @if ($allProfiles->isEmpty())
        <div class="ar-empty"><p>{{ __('dashboard.eco.no_access') }}</p><a class="ar-btn" href="{{ lroute('ecosystem.index') }}">{{ __('dashboard.eco.browse') }}</a></div>
    @elseif ($profiles->isEmpty())
        <div class="ar-empty"><p>{{ __('dashboard.eco.no_profiles_status') }}</p></div>
    @else
        <div class="ar-eco-grid">
            @foreach ($profiles as $profile)
                <a class="ar-eco-card" href="{{ route('ecosystem.dashboard.edit', $profile->id) }}">
                    <span class="ar-eco-logo">
                        @if ($logo = Img::media($profile->logo, 'thumbnail'))<img src="{{ $logo }}" alt="">@else{{ mb_substr($profile->title, 0, 1) }}@endif
                    </span>
                    <span class="ar-eco-card-copy">
                        <strong>{{ $profile->title }}</strong>
                        <small>EcoSystem Profile</small>
                    </span>
                    <span class="ar-status-chip status-{{ $profile->dashboard_status ?: 'draft' }}">{{ __('dashboard.eco.status.'.($profile->dashboard_status ?: 'draft')) }}</span>
                </a>
            @endforeach
        </div>
    @endif
</x-dashboard.eco-shell>
