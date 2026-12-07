{{-- "Μονοπάτια μας": Trail Passport fields of the routes this organization manages (TrailStewardshipController) --}}
@php
    use App\Http\Controllers\Dashboard\TrailStewardshipController as Stewardship;
    $stewardRoutes = \App\Models\Route::query()
        ->where('managed_by_organization_id', $organization->id)
        ->whereIn('status', ['published', 'pending', 'draft'])
        ->orderByRaw("FIELD(status, 'published') DESC")->orderBy('title')
        ->get();
    $canSteward = Stewardship::canSteward($user, $organization);
    $openRoute = (int) session('stewardship_route');
    $errorsBag = $errors->getBag('stewardship');
    $fmt = fn ($d) => $d ? $d->format('d/m/Y') : '—';
@endphp
<section class="ar-stewardship" x-data="{ open: {{ $openRoute ?: 'null' }} }">
    <div class="ar-block-head">
        <h2>{{ __('stewardship.tab') }} <em>{{ $stewardRoutes->count() }}</em></h2>
    </div>
    <p class="ar-help">{{ __('stewardship.intro') }}</p>

    @if ($stewardRoutes->isEmpty())
        <p class="ar-empty">{{ __('stewardship.empty') }}</p>
    @else
        <div class="ar-route-list">
            @foreach ($stewardRoutes as $r)
                @php
                    $isOpen = $openRoute === $r->id;
                    $val = fn (string $field) => $isOpen ? old($field, Stewardship::plain($r, $field)) : Stewardship::plain($r, $field);
                @endphp
                <article class="ar-route-card ar-steward-card" id="steward-{{ $r->id }}">
                    <div>
                        <h3>{{ $r->title }}</h3>
                        <div class="ar-route-meta">
                            <span class="ar-status-chip status-{{ $r->status }}">{{ __("stewardship.route_status.{$r->status}") }}</span>
                            <span>{{ __('stewardship.fields.trail_status') }}: <strong>{{ __('routes.status.'.($r->trail_status ?: 'unknown')) }}</strong></span>
                            <span>{{ __('stewardship.fields.trail_condition') }}: <strong>{{ __('routes.condition.'.($r->trail_condition ?: 'unknown')) }}</strong></span>
                            <span>{{ __('stewardship.fields.last_inspection_at') }}: <strong>{{ $fmt($r->last_inspection_at) }}</strong></span>
                        </div>
                    </div>
                    <div class="ar-route-actions">
                        @if ($r->status === 'published')
                            <a href="{{ lroute('routes.show', $r) }}" target="_blank" rel="noopener">↗ {{ __('stewardship.view') }}</a>
                        @endif
                        @if ($canSteward)
                            <button type="button" class="ar-btn ar-btn-ghost" @click="open = open === {{ $r->id }} ? null : {{ $r->id }}" :aria-expanded="open === {{ $r->id }}">{{ __('stewardship.edit') }}</button>
                        @endif
                    </div>

                    @if ($canSteward)
                        <form method="post" action="{{ route('ecosystem.dashboard.trails.update', [$organization->id, $r->id]) }}"
                              class="ar-route-form ar-steward-form" x-show="open === {{ $r->id }}" @unless ($isOpen) x-cloak @endunless>
                            @csrf @method('PUT')
                            @if ($isOpen && $errorsBag->any())
                                <div class="ar-alert ar-error" role="alert"><ul>@foreach ($errorsBag->all() as $message)<li>{{ $message }}</li>@endforeach</ul></div>
                            @endif
                            <div class="ar-form-grid ar-grid-3">
                                @foreach (['trail_status' => ['status', Stewardship::STATUS], 'trail_condition' => ['condition', Stewardship::CONDITION], 'trail_marking' => ['marking', Stewardship::MARKING]] as $field => [$labels, $options])
                                    <div>
                                        <label for="st-{{ $r->id }}-{{ $field }}">{{ __("stewardship.fields.{$field}") }}</label>
                                        <select id="st-{{ $r->id }}-{{ $field }}" name="{{ $field }}" required>
                                            @foreach ($options as $option)
                                                <option value="{{ $option }}" @selected(($val($field) ?? 'unknown') === $option)>{{ __("routes.{$labels}.{$option}") }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                @endforeach
                                @foreach (Stewardship::DATES as $field)
                                    <div>
                                        <label for="st-{{ $r->id }}-{{ $field }}">{{ __("stewardship.fields.{$field}") }}</label>
                                        <input id="st-{{ $r->id }}-{{ $field }}" type="date" name="{{ $field }}" value="{{ $val($field) }}" @if ($field !== 'next_inspection_at') max="{{ now()->toDateString() }}" @endif>
                                    </div>
                                @endforeach
                                <div class="ar-span-3">
                                    <label for="st-{{ $r->id }}-trail_warning">{{ __('stewardship.fields.trail_warning') }}</label>
                                    <textarea id="st-{{ $r->id }}-trail_warning" name="trail_warning" rows="2" maxlength="1000" placeholder="{{ __('stewardship.warning_placeholder') }}">{{ $val('trail_warning') }}</textarea>
                                </div>
                            </div>
                            <p class="ar-help">{{ __('stewardship.timeline_note') }}</p>
                            <div class="ar-form-footer">
                                <button type="submit" class="ar-hero-cta">{{ __('stewardship.save') }}</button>
                            </div>
                        </form>
                    @endif
                </article>
            @endforeach
        </div>
    @endif
</section>
