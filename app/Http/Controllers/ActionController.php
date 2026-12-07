<?php

namespace App\Http\Controllers;

use App\Models\Action;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Δράσεις: archive page (legacy page 3101, core actions/051) and single action (core actions/049). */
class ActionController extends Controller
{
    public function index(Request $request): View
    {
        $query = fn (): Builder => Action::query()
            ->where('status', 'published')
            ->with(['translations', 'thumbnail'])
            ->latest('published_at')
            ->latest('id');

        return view('actions.index', [
            // The featured action may repeat in the buckets below (as on the live site)
            'featured' => $query()->first(),
            'upcoming' => $query()->where('type', 'upcoming')->limit(3)->get(),
            'reports' => $query()->where('type', 'report')->limit(4)->get(),
        ]);
    }

    public function show(Action $action): View
    {
        abort_unless($action->status === 'published', 404);

        $action->load(['translations', 'thumbnail', 'partnerLogo', 'gallery.media']);

        return view('actions.show', ['action' => $action]);
    }
}
