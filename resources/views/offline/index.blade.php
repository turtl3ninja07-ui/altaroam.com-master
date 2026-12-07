{{-- /offline — routes saved on this device (Cache Storage, resources/js/site/offline.js). Cached by the service worker as the offline fallback page. --}}
<x-layouts.site :title="__('offline.page_title')" :description="__('offline.page_intro')" :noindex="true" body-class="page page-offline">
    <div class="ar-dev ar-offline-page"
         x-data="arOfflineList(@js(['locale' => app()->getLocale(), 'labels' => [
             'savedOn' => __('offline.saved_on', ['date' => '__DATE__']),
             'storage' => __('offline.storage', ['used' => '__USED__', 'quota' => '__QUOTA__']),
         ]]))">
        <header class="ar-dev-hero">
            <span class="ar-dev-kicker">Offline</span>
            <h1>{{ __('offline.page_title') }}</h1>
            <p>{{ __('offline.page_intro') }}</p>
        </header>

        <p class="ar-offline-banner" x-show="!online" x-cloak role="status">{{ __('offline.offline_now') }}</p>
        <p class="ar-offline-banner" x-show="!supported" x-cloak>{{ __('offline.unsupported') }}</p>

        <section class="ar-dev-section" x-show="supported">
            <ul class="ar-offline-list" x-show="items.length" x-cloak>
                <template x-for="item in items" :key="item.cache">
                    <li class="ar-offline-item">
                        <a class="ar-offline-thumb" :href="item.url">
                            <template x-if="item.image"><img :src="item.image" alt="" loading="lazy"></template>
                        </a>
                        <div class="ar-offline-body">
                            <a class="ar-offline-title" :href="item.url" x-text="item.title"></a>
                            <p class="ar-offline-meta">
                                <span x-text="savedOn(item)"></span> ·
                                <span x-text="formatBytes(item.bytes)"></span> ·
                                <span x-text="item.locale.toUpperCase()"></span>
                            </p>
                        </div>
                        <div class="ar-offline-actions">
                            <a class="ar-v3-btn-main" :href="item.url">{{ __('offline.open') }}</a>
                            <button type="button" class="ar-v3-btn-outline" @click="remove(item)">{{ __('offline.remove') }}</button>
                        </div>
                    </li>
                </template>
            </ul>

            <div class="ar-offline-empty" x-show="loaded && !items.length" x-cloak>
                <p>{{ __('offline.empty') }}</p>
                <a class="ar-v3-btn-main" href="{{ lroute('routes.index') }}">{{ __('offline.browse') }}</a>
            </div>

            <p class="ar-dev-note" x-show="storageText" x-text="storageText" x-cloak></p>
            <p class="ar-dev-note">{{ __('offline.tip') }}</p>
            <p class="ar-dev-note">{{ __('offline.attribution') }}</p>
        </section>
    </div>
</x-layouts.site>
