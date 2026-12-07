{{-- Terms of use — port of legacy [altaroam_terms] (altaroam-core pages/056). Text: lang/{locale}/legal.php --}}
@php
    $t = \App\Support\Legal::text('terms');
@endphp
<x-layouts.site :title="$t['meta_title']" :description="$t['intro']" body-class="page page-id-3218 page-terms">
    <section class="ar-terms-page" style="--ar-bg-image:url('{{ asset('images/site/back.webp') }}');--ar-logo:url('{{ asset('images/site/logo.png') }}')">

        <div class="ar-terms-overlay"></div>

        <div class="ar-terms-container">

            <div class="ar-terms-hero">
                <span class="ar-terms-kicker">{{ __('legal.kicker') }}</span>
                <h1>{{ $t['title'] }}</h1>
                <div class="ar-terms-line"></div>
                <p>{{ $t['intro'] }}</p>
            </div>

            <div class="ar-terms-grid">

                <div class="ar-terms-card ar-terms-card-large">
                    <span class="ar-terms-number">1.</span>
                    <h2>{{ $t['usage']['title'] }}</h2>
                    @foreach ($t['usage']['text'] as $paragraph)
                        <p>{{ $paragraph }}</p>
                    @endforeach
                </div>

                @foreach ($t['cards'] as $i => $card)
                    <div class="ar-terms-card">
                        <span class="ar-terms-number">{{ $i + 2 }}.</span>
                        <h3>{{ $card['title'] }}</h3>
                        <span class="ar-terms-icon">{{ $card['icon'] }}</span>
                        @foreach ($card['text'] as $paragraph)
                            <p>{{ $paragraph }}</p>
                        @endforeach
                        @isset($card['list'])
                            <ul>
                                @foreach ($card['list'] as $item)
                                    <li>{{ $item }}</li>
                                @endforeach
                            </ul>
                        @endisset
                        @foreach ($card['after'] ?? [] as $paragraph)
                            <p>{{ $paragraph }}</p>
                        @endforeach
                    </div>
                @endforeach

            </div>

            <div class="ar-terms-contact">
                <span class="ar-terms-number">{{ count($t['cards']) + 2 }}.</span>
                <h2>{{ __('legal.contact_title') }}</h2>
                <p>{{ $t['contact_text'] }}</p>
                <p class="ar-terms-legal-meta">{{ __('legal.contact_email', ['email' => config('altaroam.legal.email')]) }}@if (config('altaroam.legal.operator'))<br>{{ __('legal.operator', ['operator' => config('altaroam.legal.operator')]) }}@endif</p>
                <a href="{{ lroute('contact') }}" class="ar-terms-btn">{{ __('legal.contact_button') }}</a>
            </div>

            <div class="ar-terms-footer">{{ __('legal.updated') }}</div>

        </div>

    </section>
</x-layouts.site>
