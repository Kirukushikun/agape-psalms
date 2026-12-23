<?php

namespace App\Http\Controllers;

use App\Enums\RequestStatus;
use App\Enums\Stem;
use App\Models\LeaderKey;
use App\Models\Setlist;
use App\Models\SetlistSong;
use App\Models\SetlistTransition;
use App\Models\Song;
use App\Models\SongRequest;
use App\Models\Track;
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

    /**
     * Offline mode in Settings: everything on this person's phone. Every chart and setlist page, the practice
     * pages, the app's own build files, and (when asked for) the audio of every practice track. The version
     * changes whenever anything in the library, a setlist or a track changes, so a phone knows to update.
     */
    public function everything(): JsonResponse
    {
        $songs = Song::query()->orderBy('title')->get(['id', 'slug', 'updated_at']);
        $setlists = Setlist::with('items')->orderBy('service_date')->get();
        $ready = SongRequest::with('tracks')->where('status', RequestStatus::Ready)->orderBy('id')->get()
            ->filter(fn (SongRequest $r) => $r->tracks->count() === count(Stem::cases()));

        $pages = [route('library', [], false), route('setlists', [], false)];
        foreach ($songs as $song) {
            $pages[] = route('songs.show', $song->slug, false);
        }
        foreach ($setlists as $l) {
            $pages[] = route('setlists', ['s' => $l->id], false);
            foreach ($l->items as $i => $_) {
                $pages[] = route('setlists.show', [$l->id, $i + 1], false);
            }
        }
        foreach ($ready as $r) {
            $pages[] = route('practice', $r, false);
        }

        $stems = [];
        foreach ($ready as $r) {
            foreach ($r->tracks as $t) {
                $stems[] = ['url' => route('tracks.stem', [$r, $t->stem->value], false), 'size' => (int) $t->size];
            }
        }

        $assets = [];
        $file = public_path('build/manifest.json');
        if (is_file($file)) {
            foreach (json_decode((string) file_get_contents($file), true) ?: [] as $entry) {
                foreach ([$entry['file'] ?? null, ...($entry['css'] ?? []), ...($entry['assets'] ?? [])] as $f) {
                    if ($f) {
                        $assets[] = '/build/'.$f;
                    }
                }
            }
        }

        $version = sha1(json_encode([
            Song::count(), Song::max('updated_at'), LeaderKey::count(), LeaderKey::max('last_used_at'),
            Setlist::count(), Setlist::max('updated_at'),
            SetlistSong::orderBy('id')->get(['id', 'setlist_id', 'position', 'key_override', 'leader_user_id'])->toArray(),
            SetlistTransition::count(), SetlistTransition::max('updated_at'),
            $ready->map(fn ($r) => [$r->id, $r->updated_at?->timestamp])->all(), Track::count(), Track::max('updated_at'),
        ]));

        return response()->json([
            'version' => $version,
            'songs' => $songs->count(),
            'setlists' => $setlists->count(),
            'tracks' => $ready->count(),
            'pages' => array_values(array_unique($pages)),
            'assets' => array_values(array_unique($assets)),
            'stems' => $stems,
            'bytes' => array_sum(array_column($stems, 'size')),
        ])->header('Cache-Control', 'no-store');
    }
}
