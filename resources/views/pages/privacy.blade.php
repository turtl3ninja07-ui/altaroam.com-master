{{-- Privacy policy — port of legacy [altaroam_privacy] (altaroam-core pages/055). Text: lang/{locale}/legal.php --}}
@php
    $lines = fn (string $text) => nl2br(e($text), false);
    $p = \App\Support\Legal::text('privacy');
@endphp
<x-layouts.site :title="$p['meta_title']" :description="$p['intro']" body-class="page page-id-948 page-privacy">
    <section class="ar-privacy-page" style="--ar-bg-image:url('{{ asset('images/site/back.webp') }}');--ar-logo:url('{{ asset('images/site/logo.png') }}')">

        <div class="ar-privacy-hero">
            <div class="ar-privacy-overlay"></div>
            <div class="ar-privacy-container">
                <div class="ar-privacy-hero-content">
                    <span class="ar-privacy-kicker">{{ __('legal.kicker') }}</span>
                    <h1>{{ $p['title'] }}</h1>
                    <div class="ar-privacy-line"></div>
                    <p>{{ $p['intro'] }}</p>
                </div>
            </div>
        </div>

        <div class="ar-privacy-container">

            <div class="ar-privacy-grid">

                <div class="ar-privacy-card ar-privacy-card-large">
                    <span class="ar-privacy-number">1.</span>
                    <h2>{{ $p['collect']['title'] }}</h2>
                    <p>{{ $p['collect']['text'] }}</p>
                    <div class="ar-privacy-icons">
                        @foreach ($p['collect']['icons'] as [$emoji, $label])
                            <div class="ar-privacy-icon">
                                <span>{{ $emoji }}</span>
                                <p>{!! $lines($label) !!}</p>
                            </div>
                        @endforeach
                    </div>
                    <p class="ar-privacy-bottom">{{ $p['collect']['bottom'] }}</p>
                </div>

                @foreach ($p['cards'] as $i => $card)
                    <div class="ar-privacy-card">
                        <span class="ar-privacy-number">{{ $i + 2 }}.</span>
                        <h3>{!! $lines($card['title']) !!}</h3>
                        <span class="ar-privacy-mini-icon">{{ $card['icon'] }}</span>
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
                        @isset($card['socials'])
                            <div class="ar-privacy-socials">
                                @foreach ($card['socials'] as $emoji)
                                    <span>{{ $emoji }}</span>
                                @endforeach
                            </div>
                        @endisset
                    </div>
                @endforeach

            </div>

            <div class="ar-privacy-contact">
                <div>
                    <span class="ar-privacy-number">{{ count($p['cards']) + 2 }}.</span>
                    <h2>{{ __('legal.contact_title') }}</h2>
                    <p>{{ $p['contact_text'] }}</p>
                    <p class="ar-privacy-legal-meta">{{ __('legal.contact_email', ['email' => config('altaroam.legal.email')]) }}@if (config('altaroam.legal.operator'))<br>{{ __('legal.operator', ['operator' => config('altaroam.legal.operator')]) }}@endif</p>
                    <a href="{{ lroute('contact') }}" class="ar-privacy-btn">{{ __('legal.contact_button') }}</a>
                </div>
            </div>

            <div class="ar-privacy-footer">{{ __('legal.updated') }}</div>

        </div>

    </section>
</x-layouts.site>
