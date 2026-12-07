{{-- Refuge form: links to the refuge's stay requests and manager dashboard --}}
@if ($model?->exists)
    @php($newCount = $model->stayRequests()->where('status', 'new')->count())
    <div class="flex flex-wrap gap-3 text-sm">
        <a class="a-btn a-btn-sm" href="{{ route('admin.refuge-requests.index', ['refuge_id' => $model->id]) }}">Αιτήματα διαμονής ({{ $model->stayRequests()->count() }}, νέα: {{ $newCount }})</a>
        <a class="a-btn a-btn-sm" href="{{ route('dashboard.refuges.show', $model->id) }}" target="_blank">Ημερολόγιο διαθεσιμότητας ↗</a>
    </div>
@endif
