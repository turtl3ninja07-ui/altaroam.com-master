@php
    $formErrors = $errors->getBag('inquiry');
    $sent = session('inquiry') === 'sent';
    $fields = [
        'business_name' => ['text', 'organization', true],
        'contact_name' => ['text', 'name', true],
        'email' => ['email', 'email', true],
        'phone' => ['tel', 'tel', false],
        'website' => ['url', 'url', false],
        'area' => ['text', 'off', false],
    ];
@endphp
<x-layouts.site :title="__('partners.become.title')" :description="__('partners.become.intro')" body-class="page ar-partners-page">
    <div class="entry-content alignfull wp-block-post-content is-layout-flow">
        <section class="ar-events ar-partners">
            <header class="ar-events-hero">
                <a class="alt-refuge-back" href="{{ lroute('partners.index') }}">← {{ __('partners.back') }}</a>
                <span class="alt-kicker">{{ __('partners.kicker') }}</span>
                <h1>{{ __('partners.become.title') }}</h1>
                <p>{{ __('partners.become.intro') }}</p>
            </header>

            <div class="ar-events-wrap ar-event-layout">
                <div class="ar-event-main">
                    <ul class="ar-partner-benefits">
                        @foreach (__('partners.become.benefits') as $benefit)
                            <li>{{ $benefit }}</li>
                        @endforeach
                    </ul>
                </div>
                <div id="partner-form" class="ar-event-side alt-refuge-panel"
                     @if ($sent || $formErrors->any()) x-data x-init="$el.scrollIntoView({ block: 'start' })" @endif>
                    @if ($sent)
                        <div class="ar-stay-success" role="status">
                            <strong>{{ __('partners.become.sent_title') }}</strong>
                            <p>{{ __('partners.become.sent_text') }}</p>
                        </div>
                    @else
                        <form method="post" action="{{ lroute('partners.inquiry') }}" class="ar-stay-form" novalidate>
                            @csrf
                            @if ($formErrors->any())
                                <div class="ar-stay-errors" role="alert">{{ __('stays.form.errors') }}</div>
                            @endif
                            @foreach ($fields as $name => [$type, $ac, $required])
                                <div @class(['ar-stay-field', 'has-error' => $formErrors->has($name)])>
                                    <label for="pi-{{ $name }}">{{ __('partners.become.'.$name) }} @if ($required)<span aria-hidden="true">*</span>@endif</label>
                                    <input type="{{ $type }}" id="pi-{{ $name }}" name="{{ $name }}" value="{{ old($name) }}" autocomplete="{{ $ac }}" @if ($required) required @endif
                                           @if ($formErrors->has($name)) aria-invalid="true" aria-describedby="pi-{{ $name }}-error" @endif>
                                    @if ($formErrors->has($name))<span class="ar-stay-error" id="pi-{{ $name }}-error">{{ $formErrors->first($name) }}</span>@endif
                                </div>
                            @endforeach
                            <div @class(['ar-stay-field', 'has-error' => $formErrors->has('category')])>
                                <label for="pi-category">{{ __('partners.become.category') }}</label>
                                <select id="pi-category" name="category">
                                    <option value="">—</option>
                                    @foreach (\App\Models\LocalPartner::CATEGORIES as $c)
                                        <option value="{{ $c }}" @selected(old('category') === $c)>{{ __('partners.categories.'.$c) }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="ar-stay-hp" aria-hidden="true">
                                <label for="pi-website-url">Website URL</label>
                                <input type="text" id="pi-website-url" name="website_url" value="" tabindex="-1" autocomplete="off">
                            </div>
                            <div @class(['ar-stay-field', 'has-error' => $formErrors->has('message')])>
                                <label for="pi-message">{{ __('partners.become.message') }}</label>
                                <textarea id="pi-message" name="message" rows="5">{{ old('message') }}</textarea>
                            </div>
                            <div @class(['ar-stay-consent', 'has-error' => $formErrors->has('consent')])>
                                <label>
                                    <input type="checkbox" name="consent" value="1" @checked(old('consent')) required>
                                    <span>{!! __('partners.become.consent', ['privacy' => '<a href="'.e(lroute('privacy')).'" target="_blank" rel="noopener">'.e(__('stays.form.privacy')).'</a>']) !!}</span>
                                </label>
                                @if ($formErrors->has('consent'))<span class="ar-stay-error">{{ $formErrors->first('consent') }}</span>@endif
                            </div>
                            <button type="submit" class="ar-stay-submit">{{ __('partners.become.submit') }}</button>
                        </form>
                    @endif
                </div>
            </div>
        </section>
    </div>
</x-layouts.site>
