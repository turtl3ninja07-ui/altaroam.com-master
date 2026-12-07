{{--
    Live conditions card (Alpine arConditions, resources/js/site/conditions.js).
    Params: $condPoints (list of ['key', 'label', 'url']) or a single $condUrl, $condTitle, $condClass.
    Several points (route start + highest point) render as tabs. Hidden until a payload arrives;
    stays hidden on 204/errors. Each payload: current + 3 days with wind, gusts, precipitation,
    freezing level and thunderstorm risk (App\Services\Weather\OpenMeteo).
--}}
@php
    $condPoints = $condPoints ?? [['key' => 'here', 'label' => $condTitle, 'url' => $condUrl]];
    $condConfig = [
        'points' => array_values($condPoints),
        'locale' => app()->getLocale() === 'el' ? 'el-GR' : 'en-GB',
        'codes' => __('conditions.codes'),
        'icons' => [
            'clear' => '☀️', 'clear_night' => '🌙', 'partly' => '⛅', 'partly_night' => '☁️', 'overcast' => '☁️',
            'fog' => '🌫️', 'drizzle' => '🌦️', 'rain' => '🌧️', 'snow' => '🌨️', 'storm' => '⛈️', 'unknown' => '🌡️',
        ],
        'labels' => [
            'unknown' => __('conditions.unknown'),
            'kmh' => __('conditions.kmh'),
            'metres' => __('conditions.metres'),
            'mm' => __('conditions.mm'),
            'today' => __('conditions.today'),
            'dirs' => __('conditions.wind_dirs'),
            'caution_strong' => __('conditions.caution_strong'),
            'caution_severe' => __('conditions.caution_severe'),
            'storm_likely' => __('conditions.storm_likely'),
            'storm_possible' => __('conditions.storm_possible'),
            'storm_elsewhere' => __('conditions.storm_elsewhere'),
        ],
    ];
@endphp
<div class="{{ $condClass }} ar-cond" x-data="arConditions(@js($condConfig))" x-show="state === 'ready'" x-cloak
     aria-live="polite" data-conditions-url="{{ $condPoints[0]['url'] }}">
    <span class="ar-v3-authority-kicker ar-cond-kicker"><i class="ar-cond-live" aria-hidden="true"></i>{{ __('conditions.kicker') }}</span>
    <h3 class="ar-cond-title">{{ $condTitle }}</h3>

    @if (count($condPoints) > 1)
        <div class="ar-cond-tabs" role="tablist" aria-label="{{ __('conditions.points_label') }}">
            @foreach ($condPoints as $i => $point)
                <button type="button" role="tab" class="ar-cond-tab" data-point="{{ $point['key'] }}"
                        x-show="results[{{ $i }}]" :aria-selected="active === {{ $i }}" :class="{ 'is-active': active === {{ $i }} }"
                        @click="select({{ $i }})">
                    {{ $point['label'] }}
                    <span class="ar-cond-tab-storm" x-show="results[{{ $i }}] && results[{{ $i }}].storm_risk" aria-hidden="true">⚡</span>
                    <small x-show="results[{{ $i }}] && results[{{ $i }}].elevation" x-text="results[{{ $i }}] ? metres(results[{{ $i }}].elevation) : ''"></small>
                </button>
            @endforeach
        </div>
    @endif

    <template x-if="data">
        <div>
            <div class="ar-cond-now">
                <span class="ar-cond-icon" aria-hidden="true" x-text="icon(data.current.group, data.current.is_day)"></span>
                <div class="ar-cond-now-main">
                    <strong class="ar-cond-temp" x-text="temp(data.current.temp)"></strong>
                    <span class="ar-cond-label" x-text="label(data.current.code)"></span>
                    <small class="ar-cond-feels" x-show="data.current.feels !== null"
                           x-text="@js(__('conditions.feels')).replace(':t', data.current.feels)"></small>
                </div>
            </div>

            <div class="ar-cond-stats">
                <div><span>{{ __('conditions.wind') }}</span><strong x-text="kmh(data.current.wind) + (windDir(data.current.wind_dir) ? ' ' + windDir(data.current.wind_dir) : '')"></strong></div>
                <div :class="{ 'is-caution': data.wind_caution }"><span>{{ __('conditions.gusts') }}</span><strong x-text="kmh(data.current.gusts)"></strong></div>
                <div x-show="data.daily[0].precip_prob !== null"><span>{{ __('conditions.precip_prob') }}</span><strong x-text="data.daily[0].precip_prob + '%'"></strong></div>
                <div x-show="data.freezing_level !== null && data.freezing_level !== undefined" :class="{ 'is-caution': data.daily[0].below_zero }">
                    <span>{{ __('conditions.freezing_level') }}</span><strong x-text="metres(data.freezing_level)"></strong>
                </div>
                <div x-show="data.current.humidity !== null && (data.freezing_level === null || data.freezing_level === undefined)"><span>{{ __('conditions.humidity') }}</span><strong x-text="data.current.humidity + '%'"></strong></div>
            </div>

            <p class="ar-cond-alert is-storm" x-show="storm" x-text="storm" :class="{ 'is-severe': data.storm_risk === 'likely' }" role="note"></p>
            <p class="ar-cond-alert is-storm" x-show="!data.storm_risk && stormElsewhere" x-text="stormElsewhere" role="note"></p>
            <p class="ar-cond-alert is-wind" x-show="caution" x-text="caution" :class="{ 'is-severe': data.wind_caution === 'severe' }" role="note"></p>
            <p class="ar-cond-alert is-snow" x-show="data.snow_expected" role="note">❄ {{ __('conditions.snow_expected') }}</p>
            <p class="ar-cond-alert is-snow" x-show="data.daily.some(d => d.below_zero)" role="note">🧊 {{ __('conditions.below_freezing') }}</p>

            <h4 class="ar-cond-subhead">{{ __('conditions.forecast') }}</h4>
            <ol class="ar-cond-days">
                <template x-for="(d, i) in data.daily" :key="d.date">
                    <li class="ar-cond-day" :class="{ 'is-storm': d.storm }">
                        <span class="ar-cond-day-name" x-text="day(d.date, i)"></span>
                        <span class="ar-cond-day-icon" :title="label(d.code)" x-text="icon(d.group)"></span>
                        <span class="ar-cond-day-temp"><strong x-text="temp(d.max)"></strong> <em x-text="temp(d.min)"></em></span>
                        <span class="ar-cond-day-meta" x-show="d.precip_prob !== null" title="{{ __('conditions.precip') }}">💧 <span x-text="d.precip_prob + '%' + (d.precip ? ' · ' + mm(d.precip) : '')"></span></span>
                        <span class="ar-cond-day-meta" :class="{ 'is-caution': d.gusts >= 60 }" x-show="d.gusts !== null" title="{{ __('conditions.wind') }} / {{ __('conditions.gusts') }}">💨 <span x-text="(d.wind !== null ? d.wind + '/' : '') + d.gusts"></span></span>
                        <span class="ar-cond-day-meta" :class="{ 'is-caution': d.below_zero }" x-show="d.freezing !== null && d.freezing !== undefined" title="{{ __('conditions.freezing_level') }}">0° <span x-text="metres(d.freezing)"></span></span>
                        <span class="ar-cond-day-meta is-storm" x-show="d.storm" x-text="'⚡ ' + (d.storm === 'likely' ? @js(__('conditions.storm_short_likely')) : @js(__('conditions.storm_short_possible')))"></span>
                        <span class="ar-cond-day-meta is-snow" x-show="d.snow > 0">❄ <span x-text="@js(__('conditions.snow_cm')).replace(':v', d.snow)"></span></span>
                    </li>
                </template>
            </ol>

            <div class="ar-cond-sun">
                <div x-show="data.sunrise"><span>🌅 {{ __('conditions.sunrise') }}</span><strong x-text="data.sunrise"></strong></div>
                <div x-show="data.sunset"><span>🌇 {{ __('conditions.sunset') }}</span><strong x-text="data.sunset"></strong></div>
                <div x-show="data.uv !== null"><span>☀ {{ __('conditions.uv') }}</span><strong x-text="data.uv"></strong></div>
            </div>

            <p class="ar-cond-note" x-show="data.elevation" x-text="@js(__('conditions.elevation_note')).replace(':m', data.elevation)"></p>
            <p class="ar-cond-note">{{ __('conditions.disclaimer') }}</p>
            <p class="ar-cond-attribution">
                <a href="https://open-meteo.com/" target="_blank" rel="noopener">{{ __('conditions.attribution') }}</a>
                · <a href="https://creativecommons.org/licenses/by/4.0/" target="_blank" rel="noopener license">{{ __('conditions.license') }}</a>
            </p>
        </div>
    </template>
</div>
