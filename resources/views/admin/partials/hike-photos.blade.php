{{-- Admin: photos of a hike log (HikeLogResource) with their map placement --}}
@php $photos = $log ? $log->photos()->with('media')->get() : collect(); @endphp
<p class="a-label">{{ $field->label }}</p>
@if ($photos->isEmpty())
    <p class="text-sm text-zinc-500">—</p>
@else
    <div class="flex flex-wrap gap-3">
        @foreach ($photos as $photo)
            @continue(! $photo->media)
            <figure class="w-40">
                <a href="{{ upload_url($photo->media->path) }}" target="_blank" rel="noopener"><img src="{{ upload_url($photo->media->path) }}" alt="" class="h-28 w-40 rounded-md border object-cover"></a>
                <figcaption class="mt-1 text-xs text-zinc-500">
                    {{ $photo->isPlaced() ? round($photo->latitude, 5).', '.round($photo->longitude, 5).' ('.$photo->location_source.')' : 'Χωρίς θέση' }}
                </figcaption>
            </figure>
        @endforeach
    </div>
@endif
