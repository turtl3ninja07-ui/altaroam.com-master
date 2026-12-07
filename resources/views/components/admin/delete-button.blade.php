@props(['action', 'message' => 'Οριστική διαγραφή; Η ενέργεια δεν αναιρείται.', 'label' => 'Διαγραφή', 'small' => false])
<form method="POST" action="{{ $action }}" class="inline" x-data @submit.prevent="$store.confirm.ask($el, @js($message))">
    @csrf
    @method('DELETE')
    <button type="submit" @class(['a-btn text-red-700 hover:bg-red-50', 'a-btn-sm' => $small])>{{ $label }}</button>
</form>
