{{-- Route page: "Save for offline" (resources/js/site/offline.js) and "Embed" (resources/js/site/embed-code.js) buttons + their dialogs --}}
@unless ($isPreview)
    @php
        $offlineLabels = collect(['save', 'saved', 'panel_title', 'intro', 'estimating', 'estimate', 'capped', 'download', 'downloading', 'downloaded', 'cancel', 'done', 'update', 'remove', 'removed', 'failed', 'partial', 'my_routes', 'close'])
            ->mapWithKeys(fn ($key) => [$key => __("offline.{$key}", ['tiles' => '__TILES__', 'size' => '__SIZE__', 'percent' => '__PERCENT__', 'count' => '__COUNT__'])]);
    @endphp
    <span class="ar-oe" x-data="arOffline(@js([
        'manifest' => route('routes.offline', ['trail' => $trail, 'locale' => $locale]),
        'cache' => \App\Http\Controllers\OfflineController::CACHE_PREFIX.$locale.':'.$trail->slug,
        'offlineUrl' => lroute('offline'),
        'labels' => $offlineLabels,
    ]))" x-show="supported" x-cloak>
        <button type="button" class="ar-v3-btn-outline ar-oe-btn" @click="openPanel()" :aria-pressed="saved ? 'true' : 'false'">
            <svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true"><path fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" d="M12 3v12m0 0-4.5-4.5M12 15l4.5-4.5M4 17v2a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-2"/></svg>
            <span x-text="saved ? labels.saved : labels.save">{{ __('offline.save') }}</span>
        </button>

        <template x-teleport="body">
            <div class="ar-oe-modal" x-show="open" x-cloak x-transition.opacity @keydown.escape.window="close()" role="dialog" aria-modal="true" aria-labelledby="ar-oe-offline-title">
                <div class="ar-oe-backdrop" @click="close()"></div>
                <div class="ar-oe-dialog" x-trap.noscroll="open">
                    <button type="button" class="ar-oe-close" @click="close()" aria-label="{{ __('offline.close') }}">×</button>
                    <h2 id="ar-oe-offline-title">{{ __('offline.panel_title') }}</h2>
                    <p class="ar-oe-muted">{{ __('offline.intro') }}</p>

                    <p class="ar-oe-status" x-show="state === 'estimating'">{{ __('offline.estimating') }}</p>
                    <template x-if="plan && state === 'ready'">
                        <div>
                            <p class="ar-oe-status" x-text="estimateText()"></p>
                            <p class="ar-oe-muted" x-show="plan.capped">{{ __('offline.capped') }}</p>
                        </div>
                    </template>

                    <div class="ar-oe-progress" x-show="state === 'downloading'">
                        <div class="ar-oe-bar" role="progressbar" aria-valuemin="0" aria-valuemax="100" :aria-valuenow="percent"><span :style="`width:${percent}%`"></span></div>
                        <p class="ar-oe-status" x-text="progressText()"></p>
                    </div>

                    <p class="ar-oe-status is-ok" x-show="state === 'done'" x-text="doneText()"></p>
                    <p class="ar-oe-muted" x-show="state === 'done' && failedCount" x-text="partialText()"></p>
                    <p class="ar-oe-status is-error" x-show="state === 'error'" role="alert">{{ __('offline.failed') }}</p>
                    <p class="ar-oe-status" x-show="state === 'removed'">{{ __('offline.removed') }}</p>

                    <div class="ar-oe-actions">
                        <button type="button" class="ar-v3-btn-main" x-show="state === 'ready' || state === 'error'" @click="download()"
                                x-text="saved ? labels.update : labels.download">{{ __('offline.download') }}</button>
                        <button type="button" class="ar-v3-btn-outline" x-show="state === 'downloading'" @click="cancel()">{{ __('offline.cancel') }}</button>
                        <button type="button" class="ar-v3-btn-outline" x-show="saved && state !== 'downloading'" @click="remove()">{{ __('offline.remove') }}</button>
                        <a class="ar-oe-link" :href="config.offlineUrl" x-show="state !== 'downloading'">{{ __('offline.my_routes') }} →</a>
                    </div>
                </div>
            </div>
        </template>
    </span>

    <span class="ar-oe" x-data="arEmbed(@js([
        'base' => route('embed.routes', ['slug' => $trail->slug]),
        'lang' => $locale,
        'title' => \App\Support\RoutePresenter::title($trail->tr('title')),
        'labels' => ['copy' => __('embed.copy'), 'copied' => __('embed.copied')],
    ]))">
        <button type="button" class="ar-v3-btn-outline ar-oe-btn" @click="show()">
            <svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true"><path fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" d="m8 7-5 5 5 5m8-10 5 5-5 5"/></svg>
            <span>{{ __('embed.button') }}</span>
        </button>

        <template x-teleport="body">
            <div class="ar-oe-modal" x-show="open" x-cloak x-transition.opacity @keydown.escape.window="open = false" role="dialog" aria-modal="true" aria-labelledby="ar-oe-embed-title">
                <div class="ar-oe-backdrop" @click="open = false"></div>
                <div class="ar-oe-dialog ar-oe-dialog--wide" x-trap.noscroll="open">
                    <button type="button" class="ar-oe-close" @click="open = false" aria-label="{{ __('embed.close') }}">×</button>
                    <h2 id="ar-oe-embed-title">{{ __('embed.modal_title') }}</h2>
                    <p class="ar-oe-muted">{{ __('embed.modal_intro') }}</p>

                    <div class="ar-oe-embed-grid">
                        <div class="ar-oe-form">
                            <label>{{ __('embed.height') }}
                                <input type="number" min="240" max="1200" step="20" x-model.number="height">
                            </label>
                            <label>{{ __('embed.language') }}
                                <select x-model="lang"><option value="el">Ελληνικά</option><option value="en">English</option></select>
                            </label>
                            <label>{{ __('embed.theme') }}
                                <select x-model="theme"><option value="dark">{{ __('embed.theme_dark') }}</option><option value="light">{{ __('embed.theme_light') }}</option></select>
                            </label>
                            <label class="ar-oe-check"><input type="checkbox" x-model="profile"> {{ __('embed.show_profile') }}</label>

                            <label for="ar-oe-embed-code">{{ __('embed.code') }}</label>
                            <textarea id="ar-oe-embed-code" readonly rows="5" x-text="code()" @focus="$el.select()"></textarea>
                            <div class="ar-oe-actions">
                                <button type="button" class="ar-v3-btn-main" @click="copy()" x-text="copied ? labels.copied : labels.copy">{{ __('embed.copy') }}</button>
                                <a class="ar-oe-link" href="{{ lroute('developers') }}#embeds">{{ __('embed.docs') }} →</a>
                            </div>
                        </div>
                        <figure class="ar-oe-preview">
                            <figcaption>{{ __('embed.preview') }}</figcaption>
                            <template x-if="open">
                                <iframe :src="previewSrc" :style="`height:${clampedHeight()}px`" loading="lazy" title="{{ __('embed.preview') }}"></iframe>
                            </template>
                        </figure>
                    </div>
                </div>
            </div>
        </template>
    </span>
@endunless
