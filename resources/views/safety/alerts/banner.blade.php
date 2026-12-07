{{--
    Active hazard alerts / trail closures banner (App\Support\Safety\Hazards).
    Params: $hazardAlerts (Collection<HazardAlert>, most severe first). Renders nothing when empty.
--}}
@if ($hazardAlerts->isNotEmpty())
    @php
        $hzLocale = app()->getLocale();
        $hzDate = fn ($value) => $value?->copy()->timezone(\App\Models\HikePlan::TIMEZONE)->locale($hzLocale)->isoFormat('D MMM YYYY, HH:mm');
    @endphp
    <section class="ar-hazards" role="region" aria-label="{{ trans_choice('safety.alerts.kicker_many', $hazardAlerts->count(), ['count' => $hazardAlerts->count()]) }}">
        @foreach ($hazardAlerts as $alert)
            <article class="ar-hazard ar-hazard--{{ $alert->severity }} ar-hazard-type--{{ $alert->type }}" data-hazard="{{ $alert->id }}">
                <span class="ar-hazard-icon" aria-hidden="true">{{ $alert->icon() }}</span>
                <div class="ar-hazard-body">
                    <p class="ar-hazard-kicker">
                        {{ __("safety.types.{$alert->type}") }} · {{ __("safety.severities.{$alert->severity}") }}
                        @if ($alert->valid_from || $alert->valid_until)
                            <span class="ar-hazard-dates">
                                · {{ $alert->valid_from && $alert->valid_until
                                    ? __('safety.valid_between', ['from' => $hzDate($alert->valid_from), 'until' => $hzDate($alert->valid_until)])
                                    : ($alert->valid_until ? __('safety.valid_until', ['until' => $hzDate($alert->valid_until)]) : __('safety.valid_from', ['from' => $hzDate($alert->valid_from)])) }}
                            </span>
                        @endif
                    </p>
                    <h2 class="ar-hazard-title">{{ $alert->tr('title') }}</h2>
                    @if (filled($alert->tr('body')))
                        <p class="ar-hazard-text">{!! nl2br(e($alert->tr('body'))) !!}</p>
                    @endif
                    @if ($alert->source_url)
                        <a class="ar-hazard-source" href="{{ $alert->source_url }}" target="_blank" rel="noopener nofollow">{{ __('safety.alerts.source') }} ↗</a>
                    @endif
                </div>
            </article>
        @endforeach
    </section>
@endif
