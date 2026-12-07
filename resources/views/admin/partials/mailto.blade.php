<p class="a-label">{{ $field->label }}</p>
<a href="mailto:{{ $email }}?subject={{ rawurlencode('Re: '.($subject ?: 'AltaRoam')) }}" class="text-sm font-medium text-emerald-700 underline">{{ $email }}</a>
