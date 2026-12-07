@php($media = $mediaId ? \App\Models\Media::find($mediaId) : null)
<p class="a-label">{{ $field->label }}</p>
@if ($media)
    <a href="{{ upload_url($media->path) }}" target="_blank"><img src="{{ upload_url($media->path) }}" alt="" class="max-h-60 rounded-md border"></a>
@else
    <p class="text-sm text-zinc-500">—</p>
@endif
