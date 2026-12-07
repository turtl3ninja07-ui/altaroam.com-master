{{-- Legal page whose text was edited in /admin; same hero and styling as the default legal pages --}}
@php $p = __("legal.{$kind}"); @endphp
<x-layouts.site :title="$page->seo_title ?: $page->title" :description="$page->seo_description ?: $p['intro']"
                body-class="page page-id-{{ $kind === 'privacy' ? 948 : 3218 }} page-{{ $kind }}">
    <section class="ar-privacy-page" style="--ar-bg-image:url('{{ asset('images/site/back.webp') }}');--ar-logo:url('{{ asset('images/site/logo.png') }}')">
        <div class="ar-privacy-hero">
            <div class="ar-privacy-overlay"></div>
            <div class="ar-privacy-container">
                <div class="ar-privacy-hero-content">
                    <span class="ar-privacy-kicker">{{ __('legal.kicker') }}</span>
                    <h1>{{ $page->title }}</h1>
                    <div class="ar-privacy-line"></div>
                </div>
            </div>
        </div>
        <div class="ar-privacy-container">
            <div class="ar-privacy-card ar-privacy-card-large ar-legal-custom">
                {!! $html !!}
            </div>
        </div>
    </section>
</x-layouts.site>
