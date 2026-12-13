{{-- Footer in four columns (2026-12 slim menu): the pages that left the header live here. Styles: nav-slim.css --}}
<footer class="ar-block-footer ar-footer-cols has-off-white-color has-navy-background-color">
    <div class="ar-footer-cols-inner">
        <nav class="ar-footer-grid" aria-label="{{ __('menu.footer') }}">
            @foreach (config('altaroam.menu.footer') as $group => $items)
                <div class="ar-footer-col">
                    <h2 class="ar-footer-col-title">{{ __($group) }}</h2>
                    <ul>
                        @foreach ($items as $item)
                            <li><a href="{{ lroute($item['route']) }}">{{ __($item['label']) }}</a></li>
                        @endforeach
                    </ul>
                </div>
            @endforeach
            <div class="ar-footer-col">
                <h2 class="ar-footer-col-title">{{ __('menu.footer_follow') }}</h2>
                <ul>
                    <li><a href="{{ config('altaroam.social.facebook') }}" rel="noopener" target="_blank">Facebook</a></li>
                    <li><a href="{{ config('altaroam.social.instagram') }}" rel="noopener" target="_blank">Instagram</a></li>
                </ul>
            </div>
        </nav>
        <div class="ar-footer-bottom">
            <p>{{ __('menu.copyright', ['year' => now()->year]) }}</p>
            <p class="notranslate">
                @foreach (['el', 'en'] as $code)
                    <a href="{{ locale_url($code) }}" hreflang="{{ $code }}" lang="{{ $code }}" @class(['is-current' => $code === app()->getLocale()])>{{ strtoupper($code) }}</a>@if (! $loop->last) <span aria-hidden="true">/</span> @endif
                @endforeach
            </p>
        </div>
    </div>
</footer>
