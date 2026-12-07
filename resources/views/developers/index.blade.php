{{-- /developers — open data API (routes/api_v1.php), embeds (routes/embed.php) and licence. Text: lang/{locale}/developers.php --}}
@php
    $locale = app()->getLocale();
    $base = url('api/v1');
    $embedUrl = route('embed.routes', ['slug' => $exampleSlug]);
    $iframe = '<iframe src="'.$embedUrl.'?lang='.$locale.'&height=480&profile=1&theme=dark" width="100%" height="480" style="border:0;border-radius:16px" loading="lazy" allowfullscreen title="AltaRoam"></iframe>';
    $sample = json_encode([
        'data' => [[
            'id' => 1439, 'slug' => $exampleSlug, 'title' => '…', 'distance_km' => 12.4, 'duration_minutes' => 300, 'ascent_m' => 820,
            'difficulty' => 'moderate', 'source' => 'community', 'start' => ['lat' => 39.9, 'lng' => 20.8],
            'osm_derived' => false,
            'licence' => ['content' => ['name' => $contentLicence['name']], 'geometry' => ['name' => $contentLicence['name']]],
            'links' => ['self' => route('api.v1.routes.show', $exampleSlug), 'geojson' => route('api.v1.routes.geojson', $exampleSlug), 'gpx' => route('api.v1.routes.gpx', $exampleSlug), 'embed' => $embedUrl],
        ]],
        'meta' => ['page' => 1, 'per_page' => 20, 'total' => 20, 'last_page' => 1, 'lang' => 'el'],
        'links' => ['next' => null],
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    $link = fn (string $href, string $label) => '<a href="'.e($href).'">'.e($label).'</a>';
@endphp
<x-layouts.site :title="__('developers.meta_title')" :description="__('developers.meta_description')" body-class="page page-developers">
    <div class="ar-dev">
        <header class="ar-dev-hero">
            <span class="ar-dev-kicker">{{ __('developers.kicker') }}</span>
            <h1>{{ __('developers.title') }}</h1>
            <p>{{ __('developers.intro') }}</p>
            <nav class="ar-dev-nav" aria-label="{{ __('developers.kicker') }}">
                @foreach (__('developers.nav') as $anchor => $label)
                    <a href="#{{ $anchor }}">{{ $label }}</a>
                @endforeach
            </nav>
        </header>

        <section id="api" class="ar-dev-section">
            <h2>{{ __('developers.api_title') }}</h2>
            <ul class="ar-dev-points">
                @foreach (__('developers.api_points', ['base' => $base, 'limit' => $rateLimit]) as $point)
                    <li>{{ $point }}</li>
                @endforeach
            </ul>
        </section>

        <section id="endpoints" class="ar-dev-section">
            <h2>{{ __('developers.endpoints_title') }}</h2>
            <div class="ar-dev-table-wrap">
                <table class="ar-dev-table">
                    <thead>
                        <tr>
                            @foreach (__('developers.endpoint_head') as $head)
                                <th scope="col">{{ $head }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @foreach (__('developers.endpoints') as $path => $text)
                            <tr>
                                <td><code>GET {{ $path }}</code></td>
                                <td>{{ $text }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <p class="ar-dev-note">{{ __('developers.bbox_note') }}</p>

            <h3>{{ __('developers.example_title') }}</h3>
            <pre class="ar-dev-code"><code>curl -H "Accept: application/json" "{{ $base }}/routes?difficulty=moderate&amp;lang={{ $locale }}&amp;per_page=20"
curl -O "{{ route('api.v1.routes.gpx', $exampleSlug) }}"</code></pre>
            <p>{{ __('developers.example_response') }}</p>
            <pre class="ar-dev-code"><code>{{ $sample }}</code></pre>
        </section>

        <section id="embeds" class="ar-dev-section">
            <h2>{{ __('developers.embeds_title') }}</h2>
            <p>{{ __('developers.embeds_intro') }}</p>
            <pre class="ar-dev-code"><code>{{ $iframe }}</code></pre>
            <h3>{{ __('developers.embed_params_title') }}</h3>
            <dl class="ar-dev-params">
                @foreach (__('developers.embed_params') as $param => $text)
                    <div><dt><code>{{ $param }}</code></dt><dd>{{ $text }}</dd></div>
                @endforeach
            </dl>
            <p>{{ __('developers.embed_refuge') }}</p>
            <p class="ar-dev-note">{{ __('developers.embed_note') }}</p>
        </section>

        <section id="licence" class="ar-dev-section">
            <h2>{{ __('developers.licence_title') }}</h2>
            <p>{!! __('developers.licence_content', ['licence' => $link($contentLicence['url'], $contentLicence['name'])]) !!}</p>
            <p>{!! __('developers.licence_osm', ['licence' => $link($osmLicence['url'], 'Open Database License (ODbL) 1.0')]) !!}</p>
            <p>{{ __('developers.licence_maps') }}</p>
            <p class="ar-dev-note">{{ __('developers.licence_safety') }}</p>
        </section>

        <section id="offline" class="ar-dev-section">
            <h2>{{ __('developers.offline_title') }}</h2>
            <p>{!! __('developers.offline_text', ['link' => $link(lroute('offline'), __('offline.page_title'))]) !!}</p>
            <p>{!! __('developers.contact', ['link' => $link(lroute('contact'), __('developers.contact_link'))]) !!}</p>
        </section>
    </div>
</x-layouts.site>
