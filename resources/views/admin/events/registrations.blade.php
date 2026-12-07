{{-- Event form: sign-ups (confirmed / waitlist / cancelled) --}}
<p class="a-label">{{ $field->label }}</p>
@if ($model?->exists)
    @php($rows = $model->registrations()->orderByRaw("FIELD(status, 'confirmed', 'waitlist', 'cancelled')")->orderBy('created_at')->get())
    @if ($rows->isEmpty())
        <p class="a-help">Καμία εγγραφή ακόμα.</p>
    @else
        <table class="w-full text-sm">
            <thead><tr class="text-left text-zinc-500"><th class="py-1">Όνομα</th><th>Email</th><th>Τηλ.</th><th>Θέσεις</th><th>Κατάσταση</th><th>Ημ/νία</th></tr></thead>
            <tbody>
                @foreach ($rows as $r)
                    <tr class="border-t border-zinc-100">
                        <td class="py-1">{{ $r->name }}</td>
                        <td><a class="text-emerald-700" href="mailto:{{ $r->email }}">{{ $r->email }}</a></td>
                        <td>{{ $r->phone }}</td>
                        <td>{{ $r->spots }}</td>
                        <td>{{ ['confirmed' => 'Επιβεβαιωμένη', 'waitlist' => 'Αναμονή', 'cancelled' => 'Ακυρώθηκε'][$r->status] ?? $r->status }}</td>
                        <td>{{ $r->created_at?->format('d/m/Y H:i') }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        <p class="a-help mt-2">
            <a class="text-emerald-700" href="{{ route('admin.event-registrations.index', ['event_id' => $model->id]) }}">Διαχείριση εγγραφών →</a>
            · <a class="text-emerald-700" href="{{ route('dashboard.events.registrations', [$model->id, 'format' => 'csv']) }}">CSV ↓</a>
        </p>
    @endif
@else
    <p class="a-help">Οι εγγραφές εμφανίζονται μετά την αποθήκευση.</p>
@endif
