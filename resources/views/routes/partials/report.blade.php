{{-- Community trail reports (published, latest first) + web report form (TrailReportController) --}}
@if ($trail->status === 'published')
@php
    $reportQuery = \App\Models\TrailReport::where('route_id', $trail->id)->where('moderation_status', 'published');
    $reportCount = (clone $reportQuery)->count();
    $reports = (clone $reportQuery)->orderByDesc('created_at')->orderByDesc('id')->limit(5)->get();
    $reportAuthors = \App\Models\User::whereIn('id', $reports->pluck('user_id')->filter()->unique())->get()->keyBy('id');
    $reportPhotos = \App\Models\Media::whereIn('id', $reports->pluck('photo_media_id')->filter()->unique())->get()->keyBy('id');
    $reportErrors = $errors->getBag('report');
    $reportStatus = session('report_status');
    $canPost = \Illuminate\Support\Facades\Route::has('routes.reports.store');
    $reportConfig = [
        'open' => $reportErrors->any(),
        'lat' => old('latitude'),
        'lng' => old('longitude'),
        'labels' => ['location_set' => __('reports.location_set')],
    ];
    $oldCategories = (array) old('categories', []);
    $reportLocale = app()->getLocale();
@endphp
<section id="reports" class="ar-v3-section ar-reports-section" x-data="arTrailReport(@js($reportConfig))">
    <h2>{{ __('reports.title') }}</h2>
    <p class="ar-reports-intro">
        {{ __('reports.intro') }}
        @if ($reportCount)<span class="ar-reports-count">{{ trans_choice('reports.count', $reportCount, ['count' => $reportCount]) }}</span>@endif
    </p>

    @if ($reportStatus)
        <div class="ar-reports-flash" role="status">✓ {{ $reportStatus }}</div>
    @endif

    @if ($reports->isEmpty())
        <p class="ar-reports-empty">{{ __('reports.empty') }}</p>
    @else
        <ul class="ar-reports-list">
            @foreach ($reports as $report)
                @php
                    $categories = array_values(array_intersect((array) $report->categories, \App\Mobile\Payloads\RoutePayload::REPORT_CATEGORIES));
                    $severity = in_array($report->severity, ['info', 'caution', 'serious'], true) ? $report->severity : \App\Mobile\Payloads\RoutePayload::severity($categories);
                    $reportAuthor = $reportAuthors->get($report->user_id);
                    $photo = $reportPhotos->get($report->photo_media_id);
                @endphp
                <li class="ar-report ar-report-{{ $severity }}">
                    <div class="ar-report-head">
                        <span class="ar-report-severity">{{ __("reports.severity.{$severity}") }}</span>
                        @if ($report->maintenance_status === 'resolved')
                            <span class="ar-report-state is-resolved">✓ {{ __('reports.resolved') }}</span>
                        @elseif ($report->maintenance_status === 'acknowledged')
                            <span class="ar-report-state">{{ __('reports.acknowledged') }}</span>
                        @endif
                        <time datetime="{{ $report->created_at?->toIso8601String() }}">{{ $date($report->created_at) }}</time>
                    </div>
                    @if ($categories)
                        <div class="ar-report-tags">
                            @foreach ($categories as $category)
                                <span class="ar-report-tag">{{ __("reports.categories.{$category}") }}</span>
                            @endforeach
                        </div>
                    @endif
                    @php
                        $ratings = array_filter([
                            __('reports.trail') => $report->trail_rating ? __("reports.trail_ratings.{$report->trail_rating}") : null,
                            __('reports.marking') => $report->marking_rating ? __("reports.marking_ratings.{$report->marking_rating}") : null,
                            __('reports.water_title') => $report->water_status ? __("reports.water.{$report->water_status}") : null,
                        ]);
                    @endphp
                    @if ($ratings)
                        <dl class="ar-report-ratings">
                            @foreach ($ratings as $label => $value)
                                <div><dt>{{ $label }}</dt><dd>{{ $value }}</dd></div>
                            @endforeach
                        </dl>
                    @endif
                    @if (filled($report->comment))
                        <p class="ar-report-comment">{!! nl2br(e($report->comment)) !!}</p>
                    @endif
                    @if ($photo)
                        <a class="ar-report-photo" href="{{ \App\Support\Community\Img::media($photo) }}" target="_blank" rel="noopener">
                            <img src="{{ \App\Support\Community\Img::media($photo, 'medium') }}" alt="{{ __('reports.photo_alt') }}" loading="lazy">
                        </a>
                    @endif
                    <span class="ar-report-author">{{ __('reports.by', ['name' => $reportAuthor?->display_name ?: __('reports.anonymous')]) }}</span>
                </li>
            @endforeach
        </ul>
    @endif

    @if ($canPost)
        @auth
            <button type="button" class="ar-reports-open" x-show="!open" @click="open = true; $nextTick(() => $refs.reportForm.scrollIntoView({ behavior: 'smooth', block: 'start' }))">＋ {{ __('reports.open_form') }}</button>

            <form x-ref="reportForm" method="post" action="{{ route('routes.reports.store', $trail) }}" enctype="multipart/form-data"
                  class="ar-report-form" x-show="open" @unless ($reportErrors->any()) x-cloak @endunless>
                @csrf
                <input type="hidden" name="locale" value="{{ $reportLocale }}">
                <h3>{{ __('reports.form_title') }}</h3>
                <p class="ar-report-form-intro">{{ __('reports.form_intro') }}</p>

                @if ($reportErrors->any())
                    <div class="ar-report-errors" role="alert">
                        <ul>@foreach ($reportErrors->all() as $message)<li>{{ $message }}</li>@endforeach</ul>
                    </div>
                @endif

                <fieldset class="ar-report-fieldset">
                    <legend>{{ __('reports.categories_label') }}</legend>
                    <div class="ar-report-chips">
                        @foreach (\App\Mobile\Payloads\RoutePayload::REPORT_CATEGORIES as $category)
                            <label class="ar-report-chip">
                                <input type="checkbox" name="categories[]" value="{{ $category }}" @checked(in_array($category, $oldCategories, true))>
                                <span>{{ __("reports.categories.{$category}") }}</span>
                            </label>
                        @endforeach
                    </div>
                </fieldset>

                <div class="ar-report-grid">
                    @foreach ([
                        'trail_rating' => ['reports.trail_rating_label', \App\Http\Controllers\Conditions\TrailReportController::TRAIL_RATINGS, 'reports.trail_ratings'],
                        'marking_rating' => ['reports.marking_rating_label', \App\Http\Controllers\Conditions\TrailReportController::MARKING_RATINGS, 'reports.marking_ratings'],
                        'water_status' => ['reports.water_label', \App\Http\Controllers\Conditions\TrailReportController::WATER, 'reports.water'],
                    ] as $field => [$legend, $options, $labels])
                        <fieldset class="ar-report-fieldset">
                            <legend>{{ __($legend) }}</legend>
                            <div class="ar-report-chips">
                                @foreach ($options as $option)
                                    <label class="ar-report-chip">
                                        <input type="radio" name="{{ $field }}" value="{{ $option }}" @checked(old($field) === $option)>
                                        <span>{{ __("{$labels}.{$option}") }}</span>
                                    </label>
                                @endforeach
                            </div>
                        </fieldset>
                    @endforeach
                </div>

                <label class="ar-report-label" for="report-comment">{{ __('reports.comment_label') }}</label>
                <textarea id="report-comment" name="comment" rows="4" maxlength="1000" placeholder="{{ __('reports.comment_placeholder') }}">{{ old('comment') }}</textarea>

                <div class="ar-report-grid">
                    <div>
                        <label class="ar-report-label" for="report-photo">{{ __('reports.photo_label') }}</label>
                        <input id="report-photo" type="file" name="photo" accept="image/jpeg,image/png,image/webp">
                        <small class="ar-report-help">{{ __('reports.photo_help') }}</small>
                    </div>
                    <div x-show="canLocate">
                        <span class="ar-report-label">{{ __('reports.location_label') }}</span>
                        <input type="hidden" name="latitude" :value="lat">
                        <input type="hidden" name="longitude" :value="lng">
                        <button type="button" class="ar-report-locate" x-show="!lat" @click="locate()" :disabled="locating">
                            📍 <span x-text="locating ? @js(__('reports.locating')) : @js(__('reports.use_location'))"></span>
                        </button>
                        <p class="ar-report-help" x-show="lat" x-cloak>
                            <span x-text="locationText"></span>
                            <button type="button" class="ar-report-link" @click="clearLocation()">{{ __('reports.location_clear') }}</button>
                        </p>
                        <p class="ar-report-help is-error" x-show="locationError" x-cloak>{{ __('reports.location_error') }}</p>
                    </div>
                </div>

                <div class="ar-report-actions">
                    <button type="submit" class="ar-reports-submit">{{ __('reports.submit') }}</button>
                    <button type="button" class="ar-report-link" @click="open = false">{{ __('reports.cancel') }}</button>
                </div>
            </form>
        @else
            <button type="button" class="ar-reports-open" @click="$store.auth.open('login')">🔒 {{ __('reports.login_to_report') }}</button>
        @endauth
    @endif
</section>
@endif
