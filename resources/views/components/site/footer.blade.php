<footer class="ar-block-footer has-off-white-color has-navy-background-color">
    <div class="ar-block-footer-inner">
        <p class="has-small-font-size">{{ __('menu.copyright', ['year' => now()->year]) }}</p>
        <nav class="ar-footer-nav wp-block-navigation" aria-label="{{ __('menu.footer') }}" style="font-size:12px;font-weight:700;text-transform:uppercase">
            <ul class="wp-block-navigation__container">
                <li class="wp-block-navigation-item"><a class="wp-block-navigation-item__content" href="{{ lroute('privacy') }}">{{ __('menu.privacy') }}</a></li>
                <li class="wp-block-navigation-item"><a class="wp-block-navigation-item__content" href="{{ lroute('terms') }}">{{ __('menu.terms') }}</a></li>
                <li class="wp-block-navigation-item"><a class="wp-block-navigation-item__content" href="{{ lroute('contact') }}">{{ __('menu.contact') }}</a></li>
                <li class="wp-block-navigation-item"><a class="wp-block-navigation-item__content" href="{{ lroute('about') }}">{{ __('menu.about') }}</a></li>
            </ul>
        </nav>
        <p class="ar-footer-social has-small-font-size">
            <a href="{{ config('altaroam.social.facebook') }}" rel="noopener" target="_blank">Facebook</a> · <a href="{{ config('altaroam.social.instagram') }}" rel="noopener" target="_blank">Instagram</a>
        </p>
    </div>
</footer>
