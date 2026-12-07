{{-- Local partner form: outbound click counter (local_partner_clicks) --}}
<p class="a-label">{{ $field->label }}</p>
@if ($model?->exists)
    @php
        $byTarget = $model->clicks()->selectRaw('target, sum(clicks) as total')->groupBy('target')->pluck('total', 'target');
        $last30 = $model->clicks()->where('day', '>=', now()->subDays(30)->toDateString())->selectRaw('target, sum(clicks) as total')->groupBy('target')->pluck('total', 'target');
        $recent = $model->clicks()->where('day', '>=', now()->subDays(13)->toDateString())->selectRaw('day, sum(clicks) as total')->groupBy('day')->orderBy('day')->pluck('total', 'day');
        $labels = ['website' => 'Website', 'phone' => 'Τηλέφωνο', 'email' => 'Email'];
    @endphp
    <table class="w-full text-sm">
        <thead><tr class="text-left text-zinc-500"><th class="py-1">Στόχος</th><th>30 ημέρες</th><th>Σύνολο</th></tr></thead>
        <tbody>
            @foreach ($labels as $key => $label)
                <tr class="border-t border-zinc-100"><td class="py-1">{{ $label }}</td><td>{{ (int) ($last30[$key] ?? 0) }}</td><td>{{ (int) ($byTarget[$key] ?? 0) }}</td></tr>
            @endforeach
        </tbody>
    </table>
    @if ($recent->isNotEmpty())
        <p class="a-help mt-2">Τελευταίες 14 ημέρες:
            @foreach ($recent as $day => $total)
                <span class="mr-2">{{ \Illuminate\Support\Carbon::parse($day)->format('d/m') }}: <strong>{{ $total }}</strong></span>
            @endforeach
        </p>
    @endif
@else
    <p class="a-help">Τα κλικ εμφανίζονται μετά την αποθήκευση.</p>
@endif
