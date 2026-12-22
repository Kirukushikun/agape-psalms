<?php

namespace App\Support;

/**
 * Sunday's setlist order for the scaffold. There is no database yet, so reordering is kept in the
 * session; that lets the Setlists screen and the setlist song screen (transitions) agree. The
 * real version is a setlist_songs table (see docs/Development Plan.md, section 3).
 */
class SampleSetlist
{
    private const KEY = 'scaffold.setlist.order';

    /** @return list<array{0:string,1:string,2:string}> [title, key, artist] in the current order */
    public static function songs(): array
    {
        $base = SampleData::setlist();
        $order = session(self::KEY);
        if (! is_array($order) || count($order) !== count($base)) {
            return $base;
        }

        $byTitle = collect($base)->keyBy(0);

        return array_map(fn ($t) => $byTitle[$t], $order);
    }

    /** @param list<string> $titles */
    public static function save(array $titles): void
    {
        session([self::KEY => array_values($titles)]);
    }

    public static function reset(): void
    {
        session()->forget(self::KEY);
    }

    /** Move the song with this title to a new position (0-based). */
    public static function move(string $title, int $position): void
    {
        $titles = array_column(self::songs(), 0);
        $from = array_search($title, $titles, true);
        if ($from === false) {
            return;
        }

        array_splice($titles, $from, 1);
        array_splice($titles, max(0, min($position, count($titles))), 0, [$title]);
        self::save($titles);
    }
}
