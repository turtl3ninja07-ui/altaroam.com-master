{{-- Passport: public hike logs (App\Support\Community\Hikes::statsForUser) --}}
@php $hk = $pp['hikes'] ?? null; @endphp
@if ($hk && $hk['count'] > 0)
    <section class="ar-card ar-routes-section ar-hikes-passport">
        <div class="ar-routes-head">
            <div>
                <h3>{{ __('community.passport.title', ['name' => $name]) }}</h3>
                <p class="ar-muted">{{ __('community.passport.text') }}</p>
                <div class="ar-routes-summary">
                    <span>🥾 {{ trans_choice('community.hikes.count', $hk['count'], ['count' => $hk['count']]) }}</span>
                    <span>🗺 {{ trans_choice('community.passport.routes', $hk['routes'], ['count' => $hk['routes']]) }}</span>
                    <span>📏 {{ $hk['km'] }} km</span>
                    <span>⛰ {{ $num($hk['elevation']) }} m+</span>
                    <span>📷 {{ $hk['photos'] }}</span>
                </div>
            </div>
            @if ($hk['last'])
                <div class="ar-routes-count">{{ __('community.passport.last', ['date' => $hk['last']->copy()->locale(app()->getLocale())->isoFormat('D MMMM YYYY')]) }}</div>
            @endif
        </div>

        <ul class="ar-hike-list">
            @foreach ($hk['recent'] as $log)
                @php
                    $hikeRoute = $log->route;
                    $thumb = \App\Support\Community\Img::media($hikeRoute?->thumbnail, 'medium');
                @endphp
                <li class="ar-passport-hike">
                    @if ($thumb)<img src="{{ $thumb }}" alt="" loading="lazy">@else<span class="ar-hub-thumb"></span>@endif
                    <div>
                        <h4><a href="{{ lroute('routes.show', $hikeRoute) }}#hike-{{ $log->id }}">{{ $hikeRoute->tr('title') }}</a></h4>
                        <span class="ar-muted">{{ __('community.hikes.hiked_on', ['date' => $log->hiked_on->copy()->locale(app()->getLocale())->isoFormat('D MMMM YYYY')]) }}</span>
                    </div>
                </li>
            @endforeach
        </ul>
    </section>
@endif
