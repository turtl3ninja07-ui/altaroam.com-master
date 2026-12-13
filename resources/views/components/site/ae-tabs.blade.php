{{-- «Δράσεις & Εκδηλώσεις» is one menu item; these tabs switch between the two pages. Styles: nav-slim.css --}}
@props(['active' => 'actions'])
<nav class="ar-ae-tabs" aria-label="{{ __('menu.actions_events') }}">
    <a href="{{ lroute('actions.index') }}" @class(['is-active' => $active === 'actions']) @if ($active === 'actions') aria-current="page" @endif>{{ __('menu.actions') }}</a>
    <a href="{{ lroute('events.index') }}" @class(['is-active' => $active === 'events']) @if ($active === 'events') aria-current="page" @endif>{{ __('menu.events') }}</a>
</nav>
