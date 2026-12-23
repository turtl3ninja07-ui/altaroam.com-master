<x-mail::message>
# Νέο μήνυμα από τη φόρμα επικοινωνίας

**Όνομα:** {{ $literal($contact->name) }}<br>
**Email:** {{ $literal($contact->email) }}<br>
**Θέμα:** {{ $literal($contact->subject ?: '—') }}

<x-mail::panel>
{{ $literal($contact->message) }}
</x-mail::panel>

Απάντησε σε αυτό το email για να γράψεις απευθείας στον αποστολέα.
</x-mail::message>
