{{-- Refuge availability calendar + "Request a stay" form (App\View\Components\Refuges\StayPanel) --}}
@php
    $locale = app()->getLocale();
    $stayErrors = $errors->getBag('stay');
    $sent = session('stay') === 'sent';
    $upcoming = $upcoming();
    $statusLabels = ['open' => __('stays.status.open'), 'closed' => __('stays.status.closed'), 'full' => __('stays.status.full')];
    $weekdays = collect(range(1, 7))->map(fn ($d) => now()->startOfWeek(\Carbon\CarbonInterface::MONDAY)->addDays($d - 1)->locale($locale)->isoFormat('dd'))->all();
    $fields = [
        'name' => ['type' => 'text', 'autocomplete' => 'name', 'required' => true],
        'email' => ['type' => 'email', 'autocomplete' => 'email', 'required' => true],
        'phone' => ['type' => 'tel', 'autocomplete' => 'tel', 'required' => false],
    ];
@endphp
<section id="stay-request" class="alt-refuge-panel ar-stay"
         @if ($sent || $stayErrors->any()) x-data x-init="$el.scrollIntoView({ block: 'start' })" @endif>
    <h2 class="alt-refuge-heading">{{ __('stays.title') }}</h2>

    @if ($ranges->isNotEmpty())
        <div class="ar-stay-calendar"
             x-data="{
                ranges: @js($calendar()),
                offset: 0,
                base: @js(now()->format('Y-m')),
                locale: @js($locale === 'el' ? 'el-GR' : 'en-GB'),
                get first() { const [y, m] = this.base.split('-').map(Number); return new Date(Date.UTC(y, m - 1 + this.offset, 1)); },
                get title() { return this.first.toLocaleDateString(this.locale, { month: 'long', year: 'numeric', timeZone: 'UTC' }); },
                get cells() {
                    const first = this.first, y = first.getUTCFullYear(), m = first.getUTCMonth();
                    const days = new Date(Date.UTC(y, m + 1, 0)).getUTCDate();
                    const lead = (first.getUTCDay() + 6) % 7;
                    const cells = Array.from({ length: lead }, (_, i) => ({ key: 'b' + i, day: null }));
                    for (let d = 1; d <= days; d++) {
                        const iso = new Date(Date.UTC(y, m, d)).toISOString().slice(0, 10);
                        const range = this.rangeFor(iso);
                        cells.push({ key: iso, day: d, iso, status: range ? range.status : null, note: range ? range.note : '' });
                    }
                    return cells;
                },
                rangeFor(iso) { let hit = null; for (const r of this.ranges) { if (iso >= r.from && iso <= r.to) hit = r; } return hit; },
             }">
            <div class="ar-stay-calendar-head">
                <button type="button" class="ar-stay-nav" @click="offset--" :disabled="offset <= 0" aria-label="{{ __('stays.calendar.prev') }}">‹</button>
                <strong x-text="title" aria-live="polite">{{ now()->locale($locale)->isoFormat('MMMM YYYY') }}</strong>
                <button type="button" class="ar-stay-nav" @click="offset++" :disabled="offset >= 17" aria-label="{{ __('stays.calendar.next') }}">›</button>
            </div>
            <div class="ar-stay-grid" x-cloak aria-hidden="true">
                @foreach ($weekdays as $wd)
                    <span class="ar-stay-wd">{{ $wd }}</span>
                @endforeach
                <template x-for="cell in cells" :key="cell.key">
                    <span class="ar-stay-day" :class="cell.status ? 'is-' + cell.status : (cell.day ? '' : 'is-blank')"
                          :title="cell.note || ''" x-text="cell.day || ''"></span>
                </template>
            </div>
            <ul class="ar-stay-legend">
                @foreach ($statusLabels as $key => $label)
                    <li><i class="is-{{ $key }}"></i>{{ $label }}</li>
                @endforeach
                <li><i></i>{{ __('stays.status.unknown') }}</li>
            </ul>

            @if ($upcoming->isNotEmpty())
                <ul class="ar-stay-ranges">
                    @foreach ($upcoming as $range)
                        <li class="is-{{ $range->status }}">
                            <strong>{{ $statusLabels[$range->status] ?? $range->status }}</strong>
                            {{ $range->starts_on->locale($locale)->isoFormat('D MMM') }} – {{ $range->ends_on->locale($locale)->isoFormat('D MMM YYYY') }}
                            @if (filled($range->note))<span>· {{ $range->note }}</span>@endif
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>
    @endif

    @if ($refuge->accepts_requests)
        <p class="ar-stay-disclaimer" role="note"><strong>{{ __('stays.disclaimer_title') }}</strong> {{ __('stays.disclaimer') }}</p>

        @if ($sent)
            <div class="ar-stay-success" role="status">
                <strong>{{ __('stays.sent_title') }}</strong>
                <p>{{ __('stays.sent_text') }}</p>
            </div>
        @else
            <form method="post" action="{{ lroute('refuges.stay-request', $refuge) }}" class="ar-stay-form" novalidate>
                @csrf
                @if ($stayErrors->any())
                    <div class="ar-stay-errors" role="alert">{{ __('stays.form.errors') }}</div>
                @endif

                <div class="ar-stay-row">
                    @foreach (['arrival_date' => ['date', ['min' => now()->toDateString(), 'max' => now()->addMonths(18)->subDay()->toDateString()]], 'nights' => ['number', ['min' => 1, 'max' => 14]], 'people' => ['number', ['min' => 1, 'max' => 60]]] as $name => [$type, $attrs])
                        @php($label = __('stays.form.'.($name === 'arrival_date' ? 'arrival' : $name)))
                        <div @class(['ar-stay-field', 'has-error' => $stayErrors->has($name)])>
                            <label for="ar-stay-{{ $name }}">{{ $label }} <span aria-hidden="true">*</span></label>
                            <input type="{{ $type }}" id="ar-stay-{{ $name }}" name="{{ $name }}" required
                                   value="{{ old($name, $name === 'nights' || $name === 'people' ? ($name === 'nights' ? 1 : 2) : '') }}"
                                   @foreach ($attrs as $attr => $v) {{ $attr }}="{{ $v }}" @endforeach
                                   @if ($stayErrors->has($name)) aria-invalid="true" aria-describedby="ar-stay-{{ $name }}-error" @endif>
                            @if ($stayErrors->has($name))
                                <span class="ar-stay-error" id="ar-stay-{{ $name }}-error">{{ $stayErrors->first($name) }}</span>
                            @endif
                        </div>
                    @endforeach
                </div>

                <div class="ar-stay-row">
                    @foreach ($fields as $name => $cfg)
                        <div @class(['ar-stay-field', 'has-error' => $stayErrors->has($name)])>
                            <label for="ar-stay-{{ $name }}">{{ __('stays.form.'.$name) }} @if ($cfg['required'])<span aria-hidden="true">*</span>@endif</label>
                            <input type="{{ $cfg['type'] }}" id="ar-stay-{{ $name }}" name="{{ $name }}" autocomplete="{{ $cfg['autocomplete'] }}"
                                   value="{{ old($name, $name === 'name' ? auth()->user()?->display_name : ($name === 'email' ? auth()->user()?->email : '')) }}"
                                   @if ($cfg['required']) required @endif
                                   @if ($stayErrors->has($name)) aria-invalid="true" aria-describedby="ar-stay-{{ $name }}-error" @endif>
                            @if ($stayErrors->has($name))
                                <span class="ar-stay-error" id="ar-stay-{{ $name }}-error">{{ $stayErrors->first($name) }}</span>
                            @endif
                        </div>
                    @endforeach
                </div>

                <div class="ar-stay-hp" aria-hidden="true">
                    <label for="ar-stay-website">Website</label>
                    <input type="text" id="ar-stay-website" name="website" value="" tabindex="-1" autocomplete="off">
                </div>

                <div @class(['ar-stay-field', 'has-error' => $stayErrors->has('message')])>
                    <label for="ar-stay-message">{{ __('stays.form.message') }}</label>
                    <textarea id="ar-stay-message" name="message" rows="4" placeholder="{{ __('stays.form.message_placeholder') }}">{{ old('message') }}</textarea>
                    @if ($stayErrors->has('message'))
                        <span class="ar-stay-error">{{ $stayErrors->first('message') }}</span>
                    @endif
                </div>

                <div @class(['ar-stay-consent', 'has-error' => $stayErrors->has('consent')])>
                    <label>
                        <input type="checkbox" name="consent" value="1" @checked(old('consent')) required
                               @if ($stayErrors->has('consent')) aria-invalid="true" aria-describedby="ar-stay-consent-error" @endif>
                        <span>{!! __('stays.form.consent', ['privacy' => '<a href="'.e(lroute('privacy')).'" target="_blank" rel="noopener">'.e(__('stays.form.privacy')).'</a>']) !!}</span>
                    </label>
                    @if ($stayErrors->has('consent'))
                        <span class="ar-stay-error" id="ar-stay-consent-error">{{ $stayErrors->first('consent') }}</span>
                    @endif
                </div>

                <button type="submit" class="ar-stay-submit">{{ __('stays.form.submit') }}</button>
            </form>
        @endif
    @endif
</section>
