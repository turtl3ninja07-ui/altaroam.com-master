{{-- #stages: multi-day itinerary (core 083, ar_multiday_stages) --}}
@php
    $stageCount = $stages->count();
@endphp
<section id="stages" class="ar-v3-section ar-md-public-section">
    <div class="ar-md-public-heading">
        <div>
            <span class="ar-md-public-kicker">{{ __('routes.md_kicker') }}</span>
            <h2>{{ __('routes.md_title') }}</h2>
            <p>{{ __('routes.md_text', ['days' => $totalDays ?: $stageCount, 'stages' => $stageCount]) }}</p>
        </div>
        <div class="ar-md-public-count"><strong>{{ $stageCount }}</strong><span>{{ __('routes.md_stages') }}</span></div>
    </div>

    <div class="ar-md-public-list" x-data="stageMaps">
        @foreach ($stages as $i => $stage)
            @php
                $day = max(1, (int) ($stage->day ?: $i + 1));
                $stageTitle = $stage->tr('title');
                $start = $stage->tr('start');
                $finish = $stage->tr('finish');
                $desc = $stage->tr('description');
                $linked = $stage->linked_route_id ? $stageRoutes->get($stage->linked_route_id) : null;
                $internal = $linked ? lroute('routes.show', $linked) : null;
                $link = $internal ?: \App\Support\RoutePresenter::externalUrl($stage->source_url);
                $gpx = \App\Support\RoutePresenter::externalUrl($stage->gpx_url);
                $mapToken = $gpx ? \App\Support\Dashboard\Uploads::stageGpxToken($gpx) : null;
                $difficultyLabel = $stage->difficulty ? (__('routes.stage_difficulty')[$stage->difficulty] ?? null) : null;
                $distance = $stage->distance_km ? rtrim(rtrim(number_format($stage->distance_km, 1, ',', ''), '0'), ',') : null;
            @endphp
            <article class="ar-md-public-stage">
                <div class="ar-md-public-day">
                    <small>{{ __('routes.md_day') }}</small>
                    <strong>{{ $day }}</strong>
                </div>
                <div class="ar-md-public-stage-body">
                    <div class="ar-md-public-stage-head">
                        <div>
                            <span>{{ __('routes.md_stage_of', ['day' => $day, 'total' => $stageCount]) }}</span>
                            <h3>{{ $stageTitle ?: trim($start.' → '.$finish) }}</h3>
                        </div>
                        @if ($difficultyLabel)
                            <em class="ar-md-difficulty ar-md-difficulty-{{ $stage->difficulty }}">{{ $difficultyLabel }}</em>
                        @endif
                    </div>

                    @if ($start || $finish)
                        <div class="ar-md-public-route-line"><span>{{ $start ?: '—' }}</span><i>→</i><span>{{ $finish ?: '—' }}</span></div>
                    @endif

                    @if ($distance || $stage->ascent_m)
                        <div class="ar-md-public-metrics">
                            @if ($distance)<span><small>{{ __('routes.md_distance') }}</small><strong>{{ $distance }} km</strong></span>@endif
                            @if ($stage->ascent_m)<span><small>{{ __('routes.md_ascent') }}</small><strong>+{{ abs($stage->ascent_m) }} m</strong></span>@endif
                        </div>
                    @endif

                    @if (filled($desc))
                        <p>{!! nl2br(e($desc)) !!}</p>
                    @endif

                    @if ($link || $gpx)
                        <div class="ar-md-public-actions">
                            @if ($link)
                                <a href="{{ $link }}" @unless ($internal) target="_blank" rel="noopener" @endunless>{{ $internal ? __('routes.md_view_stage') : __('routes.md_full_description') }}</a>
                            @endif
                            @if ($gpx)
                                <a class="is-gpx" href="{{ $gpx }}" target="_blank" rel="noopener" download>{{ __('routes.md_stage_gpx') }}</a>
                            @endif
                            @if ($mapToken)
                                <button type="button" class="is-map" aria-controls="stage-map-{{ $stage->id }}" :aria-expanded="(open === {{ $stage->id }}).toString()"
                                        @click="toggle({{ $stage->id }}, $el)"
                                        x-text="open === {{ $stage->id }} ? @js(__('routes.md_map_close')) : @js(__('routes.md_map_open'))">{{ __('routes.md_map_open') }}</button>
                            @endif
                        </div>
                        @if ($mapToken)
                            <div id="stage-map-{{ $stage->id }}" class="ar-md-public-map">
                                <template x-if="open === {{ $stage->id }}">
                                    <x-site.map :url="route('gpx.stage.map', $mapToken)" height="380px" osm :profile="false" :label="__('routes.md_map_label', ['stage' => $stageTitle ?: trim($start.' → '.$finish)])" />
                                </template>
                            </div>
                        @endif
                    @endif
                </div>
            </article>
        @endforeach
    </div>
</section>
