<?php

namespace App\Http\Controllers;

use App\Models\Setlist;
use App\Services\Setlists;
use Illuminate\Http\JsonResponse;

/**
 * What "Keep on this phone" saves for a setlist: the pages to keep, and a version that changes
 * whenever anything on them would (order, keys, leaders, transitions, a song's chart). The phone
 * compares versions to know when its copy is out of date.
 */
class OfflineController extends Controller
{
    public function setlist(Setlist $setlist, Setlists $setlists): JsonResponse
    {
        $items = $setlist->items()->with(['song', 'transition'])->get();

        $urls = [route('setlists', ['s' => $setlist->id], false)];
        foreach ($items as $i => $_) {
            $urls[] = route('setlists.show', [$setlist->id, $i + 1], false);
        }
        foreach ($items as $it) {
            $urls[] = route('songs.show', $it->song->slug, false);
        }
        $urls[] = route('library', [], false);

        $version = sha1(json_encode([
            $setlist->name, $setlist->service_date->toDateString(), $setlist->leader_user_id,
            $items->map(fn ($it) => [
                $it->id, $it->position, $it->key_override, $it->leader_user_id,
                $it->song->updated_at?->timestamp, $it->transition?->updated_at?->timestamp,
            ])->all(),
        ]));

        return response()->json([
            'name' => $setlist->name,
            'count' => $items->count(),
            'version' => $version,
            'urls' => array_values(array_unique($urls)),
        ])->header('Cache-Control', 'no-store');
    }
}
