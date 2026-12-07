<?php

namespace App\Http\Controllers\Mobile;

use App\Mobile\MobileAuth;
use App\Mobile\MobileError;
use App\Mobile\Text;
use App\Models\Favorite;
use App\Models\Route;
use App\Models\RouteCompletion;
use App\Models\RouteDraft;
use App\Models\RouteNote;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Favorites and the account sync of completed routes, notes and the route draft. */
class MeController extends MobileController
{
    public function favorites(Request $request): JsonResponse
    {
        $user = MobileAuth::user($request);

        if ($request->isMethod('POST')) {
            $ids = $this->param($request, 'ids');
            $ids = is_array($ids) ? array_values(array_unique(array_filter(array_map(fn ($v) => $this->absint($v), $ids)))) : [];
            $published = Route::published()->whereIn('id', $ids)->pluck('id')->flip();
            $ids = array_values(array_filter($ids, fn ($id) => isset($published[$id])));

            DB::transaction(function () use ($user, $ids) {
                Favorite::where('user_id', $user->id)->delete();
                $now = now();
                // created_at keeps the client's order for GET
                Favorite::insert(array_map(fn ($id, $i) => [
                    'user_id' => $user->id, 'route_id' => $id, 'created_at' => $now->copy()->addSeconds($i),
                ], $ids, array_keys($ids)));
            });

            return $this->json(['ids' => $ids]);
        }

        $ids = Favorite::where('user_id', $user->id)->orderBy('created_at')->orderBy('route_id')->pluck('route_id')
            ->map(fn ($id) => (int) $id)->filter()->unique()->values()->all();

        return $this->json(['ids' => $ids]);
    }

    public function state(Request $request): JsonResponse
    {
        $user = MobileAuth::user($request);
        $draft = RouteDraft::where('user_id', $user->id)->first();

        return $this->json([
            'completed' => $this->completedItems($user->id),
            'notes' => $this->notes($user->id),
            'draft' => $draft ? self::draftPayload($draft->payload) : null,
            'server_time' => gmdate(DATE_ATOM),
        ]);
    }

    private function completedItems(int $userId): array
    {
        return RouteCompletion::where('user_id', $userId)->orderBy('id')->get()->map(fn (RouteCompletion $c) => [
            'routeId' => (int) $c->route_id,
            'completedAt' => (string) $c->completed_at,
            'duration' => (string) $c->duration,
            'note' => (string) $c->note,
            'savedAt' => (string) $c->saved_at,
        ])->all();
    }

    /** Object keyed by route id; [] when empty (PHP array semantics). */
    private function notes(int $userId): array
    {
        $notes = [];
        foreach (RouteNote::where('user_id', $userId)->orderBy('id')->get() as $note) {
            $notes[(int) $note->route_id] = ['note' => (string) $note->note, 'updatedAt' => (string) $note->updated_at];
        }

        return $notes;
    }

    private function routeParam(Request $request): int
    {
        $id = $this->absint($this->param($request, 'route_id'));
        $this->publishedRoute($id);

        return $id;
    }

    public function completed(Request $request): JsonResponse
    {
        $user = MobileAuth::user($request);
        $routeId = $this->routeParam($request);

        if ($request->isMethod('DELETE')) {
            RouteCompletion::where('user_id', $user->id)->where('route_id', $routeId)->delete();
        } else {
            RouteCompletion::updateOrCreate(['user_id' => $user->id, 'route_id' => $routeId], [
                'completed_at' => Text::sanitizeText($this->param($request, 'completed_at')),
                'duration' => Text::sanitizeText($this->param($request, 'duration')),
                'note' => Text::sanitizeTextarea($this->param($request, 'note')),
                'saved_at' => gmdate(DATE_ATOM),
            ]);
        }

        return $this->json(['items' => $this->completedItems($user->id)]);
    }

    public function notesUpdate(Request $request): JsonResponse
    {
        $user = MobileAuth::user($request);
        $routeId = $this->routeParam($request);

        if ($request->isMethod('DELETE')) {
            RouteNote::where('user_id', $user->id)->where('route_id', $routeId)->delete();
        } else {
            $note = Text::sanitizeTextarea($this->param($request, 'note'));
            if (Text::length($note) > 3000) {
                throw new MobileError('altaroam_note_too_long', 'Η σημείωση είναι πολύ μεγάλη.', 400);
            }
            RouteNote::updateOrCreate(['user_id' => $user->id, 'route_id' => $routeId], [
                'note' => $note,
                'updated_at' => gmdate(DATE_ATOM),
            ]);
        }

        return $this->json(['notes' => $this->notes($user->id)]);
    }

    public function draft(Request $request): JsonResponse
    {
        $user = MobileAuth::user($request);

        if ($request->isMethod('DELETE')) {
            RouteDraft::where('user_id', $user->id)->delete();

            return $this->json(['draft' => null]);
        }

        $data = $this->param($request, 'data');
        if (! is_array($data)) {
            throw new MobileError('altaroam_draft_invalid', 'Το πρόχειρο δεν είναι έγκυρο.', 400);
        }
        $clean = [];
        foreach ($data as $key => $value) {
            $key = Text::sanitizeKey((string) $key);
            if (is_scalar($value)) {
                $clean[$key] = Text::sanitizeTextarea(is_bool($value) ? ($value ? '1' : '') : (string) $value);
            }
        }
        $draft = [
            'version' => 2,
            'step' => min(6, max(0, $this->absint($this->param($request, 'step')))),
            'data' => $clean,
            'updatedAt' => gmdate(DATE_ATOM),
        ];
        // MySQL JSON columns reorder object keys; keep the client's key order alongside
        RouteDraft::updateOrCreate(['user_id' => $user->id], [
            'payload' => $draft + ['_keys' => array_map('strval', array_keys($clean))],
            'updated_at' => now(),
        ]);

        return $this->json(['draft' => $draft]);
    }

    /** Rebuild the stored draft in its legacy key order {version, step, data, updatedAt}. */
    public static function draftPayload(mixed $payload): ?array
    {
        if (! is_array($payload)) {
            return null;
        }
        $data = is_array($payload['data'] ?? null) ? $payload['data'] : [];
        if (isset($payload['_keys']) && is_array($payload['_keys'])) {
            $ordered = [];
            foreach ($payload['_keys'] as $key) {
                if (array_key_exists($key, $data)) {
                    $ordered[$key] = $data[$key];
                }
            }
            $data = $ordered + $data;
        }
        $draft = [
            'version' => $payload['version'] ?? 2,
            'step' => $payload['step'] ?? 0,
            'data' => $data,
            'updatedAt' => $payload['updatedAt'] ?? null,
        ];
        foreach ($payload as $key => $value) {
            if (! array_key_exists($key, $draft) && $key !== '_keys') {
                $draft[$key] = $value;
            }
        }

        return $draft;
    }
}
