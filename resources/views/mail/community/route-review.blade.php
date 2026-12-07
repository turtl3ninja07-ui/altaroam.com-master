Νέα διαδρομή περιμένει έλεγχο στο AltaRoam.

Τίτλος: {{ $route->title }}
Συντάκτης: {{ $author?->display_name ?: '—' }}{{ $author?->email ? ' <'.$author->email.'>' : '' }}
@if ($route->location)
Περιοχή: {{ $route->location }}
@endif

Έλεγχος και έγκριση:
{{ $reviewUrl }}

@if ($previewUrl)
Προεπισκόπηση:
{{ $previewUrl }}
@endif

Η ομάδα του AltaRoam
