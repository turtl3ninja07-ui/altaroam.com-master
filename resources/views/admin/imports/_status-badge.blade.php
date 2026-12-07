@php($tones = ['pending' => 'bg-zinc-100 text-zinc-700', 'running' => 'bg-sky-100 text-sky-800', 'done' => 'bg-emerald-100 text-emerald-800', 'failed' => 'bg-red-100 text-red-800'])
@php($labels = ['pending' => 'Σε αναμονή', 'running' => 'Σε εξέλιξη', 'done' => 'Ολοκληρώθηκε', 'failed' => 'Απέτυχε'])
<span class="a-badge {{ $tones[$status] ?? 'bg-zinc-100 text-zinc-700' }}">{{ $labels[$status] ?? $status }}</span>
