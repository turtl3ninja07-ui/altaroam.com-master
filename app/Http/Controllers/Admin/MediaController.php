<?php

namespace App\Http\Controllers\Admin;

use App\Admin\Support\MediaUploader;
use App\Http\Controllers\Controller;
use App\Models\Media;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Media library: Media rows on the `uploads` disk. */
class MediaController extends Controller
{
    public function index(Request $request): View
    {
        return view('admin.media.index', [
            'items' => $this->query($request)->paginate(48)->withQueryString(),
        ]);
    }

    /** JSON for the media picker modal. */
    public function picker(Request $request): JsonResponse
    {
        $items = $this->query($request)->where('mime', 'like', 'image/%')->limit(60)->get();

        return response()->json(['data' => $items->map(fn (Media $m) => [
            'id' => $m->id,
            'title' => $m->title ?: basename($m->path),
            'url' => upload_url($m->path),
            'thumb' => $this->thumb($m),
        ])]);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'files' => ['required', 'array', 'max:30'],
            'files.*' => MediaUploader::FILE_RULES,
        ], [], ['files' => 'Αρχεία', 'files.*' => 'Αρχείο']);

        foreach ($request->file('files') as $file) {
            MediaUploader::store($file, $request->user()->id);
        }

        return back()->with('success', count($request->file('files')).' αρχεία ανέβηκαν.');
    }

    public function update(Request $request, Media $media): RedirectResponse
    {
        $media->update($request->validate([
            'title' => ['nullable', 'string', 'max:255'],
            'alt' => ['nullable', 'string', 'max:500'],
            'caption' => ['nullable', 'string', 'max:2000'],
        ]));

        return back()->with('success', 'Αποθηκεύτηκε.');
    }

    public function destroy(Media $media): RedirectResponse
    {
        MediaUploader::delete($media);

        return back()->with('success', 'Το αρχείο διαγράφηκε.');
    }

    private function query(Request $request)
    {
        return Media::query()
            ->when($request->filled('q'), fn ($q) => $q->where(fn ($w) => $w->where('title', 'like', '%'.$request->q.'%')->orWhere('path', 'like', '%'.$request->q.'%')->orWhere('alt', 'like', '%'.$request->q.'%')))
            ->when($request->query('type') === 'image', fn ($q) => $q->where('mime', 'like', 'image/%'))
            ->when($request->query('type') === 'other', fn ($q) => $q->where(fn ($w) => $w->whereNull('mime')->orWhere('mime', 'not like', 'image/%')))
            ->latest('id');
    }

    public function thumb(Media $media): ?string
    {
        $sizes = (array) $media->sizes;
        $file = $sizes['medium']['file'] ?? $sizes['thumbnail']['file'] ?? null;
        $dir = trim(dirname($media->path), '.');

        return upload_url($file ? ltrim($dir.'/'.$file, '/') : $media->path);
    }
}
