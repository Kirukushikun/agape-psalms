<?php

namespace App\Support;

use App\Events\ContentChanged;
use Illuminate\Support\Facades\Cache;

/**
 * Who last changed a setlist or a song's chart, and when.
 *
 * A "key" is "setlist:3", "song:7", or "setlist:*" (any setlist). Every page that shows such content
 * carries the versions it was drawn from (data-watch). A change bumps the version and tells the phones;
 * a phone whose page is older than the newest version, by someone else, offers a Refresh. Phones that
 * missed the broadcast ask for the versions again (/changes) when they come back or reconnect.
 *
 * The version is a microsecond clock, so "newer" is a plain comparison. It lives in the cache: losing it
 * only means a page has nothing to compare against until the next change.
 */
class Revisions
{
    /** Call after the change is saved. $gone is for a deletion: there is nothing left to refresh into. */
    public static function bump(string $type, int $id, ?string $title, bool $gone = false): void
    {
        $user = auth()->user();
        $revision = ['v' => (int) (microtime(true) * 1_000_000), 'by' => $user?->id, 'name' => $user?->name, 'title' => $title, 'gone' => false];

        $specific = "{$type}:{$id}";
        Cache::forever(self::slot($specific), $gone ? ['gone' => true] + $revision : $revision);
        Cache::forever(self::slot("{$type}:*"), $revision);

        // The change stands even if the realtime server is down; phones catch up through /changes.
        try {
            event(new ContentChanged([$specific, "{$type}:*"], ['gone' => $gone] + $revision));
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /**
     * @param  list<string>  $keys
     * @return array<string, array{v:int, by:?int, name:?string, title:?string, gone:bool}>  only keys that have a revision
     */
    public static function read(array $keys): array
    {
        $out = [];
        foreach ($keys as $key) {
            if (preg_match('/^(setlist|song):(\d+|\*)$/', $key) && ($r = Cache::get(self::slot($key)))) {
                $out[$key] = $r;
            }
        }

        return $out;
    }

    /** The data-watch attribute: each key with the version this page is being drawn from (0 = none yet). The first key is the page's own. */
    public static function attr(array $keys): string
    {
        $read = self::read($keys);

        return json_encode(array_combine($keys, array_map(fn ($k) => $read[$k]['v'] ?? 0, $keys)));
    }

    private static function slot(string $key): string
    {
        return 'rev:'.$key;
    }
}
