@use('App\Support\Events\EventPresenter')
<x-layouts.site :title="__('events.manage.title')" :noindex="true" body-class="page ar-events-page">
    <div class="entry-content alignfull wp-block-post-content is-layout-flow">
        <section class="ar-events">
            <div class="ar-events-wrap ar-event-manage">
                <div class="alt-refuge-panel">
                    <span class="alt-kicker">{{ __('events.manage.title') }}</span>
                    <h1><a href="{{ lroute('events.show', $event) }}">{{ $event->tr('title') }}</a></h1>
                    <p>📅 {{ EventPresenter::when($event) }}</p>

                    @if (session('status'))
                        <p class="ar-stay-success" role="status">{{ session('status') }}</p>
                    @endif

                    <dl class="ar-event-facts">
                        <div><dt>{{ __('events.signup.name') }}</dt><dd>{{ $registration->name }}</dd></div>
                        <div><dt>{{ __('events.signup.email') }}</dt><dd>{{ $registration->email }}</dd></div>
                        <div><dt>{{ __('events.signup.spots') }}</dt><dd>{{ $registration->spots }}</dd></div>
                        <div><dt>{{ __('events.manage.status') }}</dt><dd><strong>{{ __('events.registration_statuses.'.$registration->status) }}</strong></dd></div>
                    </dl>

                    @if ($registration->status !== 'cancelled' && ! $event->isPast() && $event->status !== 'cancelled')
                        <form method="post" action="{{ lroute('events.cancel', $registration) }}" x-data @submit="if (! confirm(@js(__('events.manage.confirm')))) $event.preventDefault()">
                            @csrf
                            <button type="submit" class="ar-stay-submit is-danger">{{ __('events.manage.cancel') }}</button>
                        </form>
                    @endif
                    <p><a href="{{ route('events.ics', $event) }}" download>📆 {{ __('events.add_ics') }}</a></p>
                </div>
            </div>
        </section>
    </div>
</x-layouts.site>
