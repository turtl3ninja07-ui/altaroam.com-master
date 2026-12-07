@php($gpx = $model?->gpx)
<div class="space-y-2 rounded-md border border-zinc-200 p-3 text-sm">
    <p class="a-label mb-0">GPX</p>
    @if ($gpx)
        <p>Τρέχον αρχείο: <span class="font-mono text-xs">{{ $gpx->original_name ?: basename($gpx->path) }}</span>
            @if ($gpx->size) <span class="text-zinc-500">({{ number_format($gpx->size / 1024, 0) }} KB)</span>@endif
            @if ($gpx->disk === 'uploads') · <a class="text-emerald-700 underline" href="{{ upload_url($gpx->path) }}" target="_blank">λήψη</a>@endif
        </p>
        @if ($gpx->min_ele !== null)<p class="text-xs text-zinc-500">Υψόμετρο: {{ $gpx->min_ele }}–{{ $gpx->max_ele }} μ</p>@endif
    @else
        <p class="text-zinc-500">Δεν υπάρχει GPX.</p>
    @endif
    <input type="file" name="gpx_file" accept=".gpx" class="block text-xs">
    <label class="flex items-center gap-2 text-xs">
        <input type="checkbox" name="gpx_apply_stats" value="1" class="rounded border-zinc-300 text-emerald-700">
        Ενημέρωση απόστασης, υψομετρικών, αφετηρίας/τερματισμού από το νέο GPX
    </label>
    @error('gpx_file')<p class="a-error">{{ $message }}</p>@enderror
</div>
