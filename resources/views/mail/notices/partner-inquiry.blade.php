<x-mail::altaroam-notice>
{{ __('partners.mail.intro') }}

<x-mail::panel>
**{{ __('partners.become.business_name') }}:** {{ $inquiry->business_name }}<br>
**{{ __('partners.become.contact_name') }}:** {{ $inquiry->contact_name }}<br>
**{{ __('partners.become.email') }}:** {{ $inquiry->email }}<br>
@if ($inquiry->phone)
**{{ __('partners.become.phone') }}:** {{ $inquiry->phone }}<br>
@endif
@if ($inquiry->website)
**{{ __('partners.become.website') }}:** {{ $inquiry->website }}<br>
@endif
@if ($inquiry->category)
**{{ __('partners.become.category') }}:** {{ __('partners.categories.'.$inquiry->category) }}<br>
@endif
@if ($inquiry->area)
**{{ __('partners.become.area') }}:** {{ $inquiry->area }}<br>
@endif
</x-mail::panel>

@if ($inquiry->message)
{{ $inquiry->message }}
@endif

<x-mail::button :url="route('admin.partner-inquiries.edit', $inquiry->id)">
{{ __('partners.mail.cta') }}
</x-mail::button>
</x-mail::altaroam-notice>
