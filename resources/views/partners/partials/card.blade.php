{{-- One local partner card. $partner (LocalPartner), $full (bool: directory card with description) --}}
@php
    $full ??= false;
    $sponsored = $partner->isSponsored();
    $logo = \App\Support\Community\Img::media($partner->logo, 'medium');
    $rel = $sponsored ? 'sponsored noopener' : 'nofollow noopener';
    $beacon = fn (string $target) => "navigator.sendBeacon && navigator.sendBeacon('".route('partners.click', [$partner, $target])."', new URLSearchParams({ _token: '".csrf_token()."' }))";
@endphp
<article @class(['ar-partner-card', 'is-sponsored' => $sponsored, 'is-featured' => $partner->featured])>
    <div class="ar-partner-head">
        @if ($logo)
            <img class="ar-partner-logo" src="{{ $logo }}" alt="{{ $partner->name }}" loading="lazy" decoding="async" width="56" height="56">
        @else
            <span class="ar-partner-logo ar-partner-initial" aria-hidden="true">{{ mb_substr($partner->name, 0, 1) }}</span>
        @endif
        <div>
            <div class="ar-partner-tags">
                <span class="ar-partner-category">{{ __('partners.categories.'.$partner->category) }}</span>
                @if ($sponsored)
                    <span class="ar-partner-sponsored">{{ __('partners.sponsored') }}</span>
                @endif
            </div>
            <h3>{{ $partner->name }}</h3>
            @if (filled($partner->tr('location')))
                <span class="ar-partner-location">📍 {{ $partner->tr('location') }}</span>
            @endif
        </div>
    </div>

    @if (filled($partner->tr('tagline')))
        <p class="ar-partner-tagline">{{ $partner->tr('tagline') }}</p>
    @endif
    @if ($full && filled($partner->tr('description')))
        <p class="ar-partner-description">{!! nl2br(e($partner->tr('description'))) !!}</p>
    @endif

    <div class="ar-partner-actions">
        @if ($partner->targetUrl('website'))
            <a href="{{ route('partners.visit', $partner) }}" target="_blank" rel="{{ $rel }}">{{ __('partners.website') }} ↗</a>
        @endif
        @if ($phone = $partner->targetUrl('phone'))
            <a href="{{ $phone }}" x-data @click="{{ $beacon('phone') }}">☎ {{ $partner->phone }}</a>
        @endif
        @if ($email = $partner->targetUrl('email'))
            <a href="{{ $email }}" x-data @click="{{ $beacon('email') }}">✉ {{ __('partners.email') }}</a>
        @endif
    </div>
</article>
