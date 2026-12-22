<?php

namespace App\Services;

/**
 * Chords that lead from one song into the next in a setlist.
 *
 * A saved transition stores a recipe, never the result: the From chord (or null for "the last
 * chord of this song"), the name of the section to land on in the next song, and a style. The
 * chords are worked out here every time from whichever song is now next, so reordering the
 * setlist or changing a key keeps them right. Pure functions; unit tested.
 *
 * A song is ['title' => string, 'key' => string, 'sections' => [[name, [chordpro lines]], ...]].
 */
class TransitionResolver
{
    /** [id, label, hint] */
    public const STYLES = [
        ['dir', 'Direct', 'Count in and start'],
        ['dom', 'Dominant', 'The V7 pulls you in'],
        ['pivot', 'ii–V', 'Smooth, for slower songs'],
        ['lift', 'Sus lift', 'Builds into a big start'],
    ];

    private const FLAT_KEYS = ['F', 'Bb', 'Eb', 'Ab', 'Db', 'Gb', 'Dm', 'Gm', 'Cm'];

    public static function root(string $chord): string
    {
        return preg_match('/^[A-G][#b]?/', $chord, $m) ? $m[0] : 'C';
    }

    /** A note some semitones above a root, spelled for the key. */
    public static function note(string $root, int $steps, string $key): string
    {
        $i = Chords::index($root) ?? 0;
        $names = in_array($key, self::FLAT_KEYS, true) ? Chords::FLAT : Chords::SHARP;

        return $names[(($i + $steps) % 12 + 12) % 12];
    }

    /** I, ii, iii, IV, V, vi, V7 of a key: the chords offered as a From. */
    public static function diatonic(string $key): array
    {
        return array_map(
            fn ($d) => self::note($key, $d[0], $key).$d[1],
            [[0, ''], [2, 'm'], [4, 'm'], [5, ''], [7, ''], [9, 'm'], [7, '7']],
        );
    }

    /** @return list<string> */
    public static function chordsIn(string $line): array
    {
        preg_match_all('/\[([^\]]+)\]/', $line, $m);

        return $m[1];
    }

    public static function lastChord(array $song): string
    {
        $lines = $song['sections'][count($song['sections']) - 1][1];

        $chords = self::chordsIn($lines[count($lines) - 1]);

        return $chords ? end($chords) : $song['key'];
    }

    public static function firstChord(array $song, int $section): string
    {
        return self::chordsIn($song['sections'][$section][1][0])[0] ?? $song['key'];
    }

    /** @return list<string> the chords from $from to $to in the style */
    public static function suggest(string $from, string $to, string $style, string $key): array
    {
        $r = self::root($to);

        return match ($style) {
            'dir' => $from === $to ? [$from, self::note($r, 5, $key), self::note($r, 7, $key), $to] : [$from, $to],
            'dom' => [$from, self::note($r, 7, $key).'7', $to],
            'pivot' => [$from, self::note($r, 2, $key).'m', self::note($r, 7, $key), $to],
            default => [$from, self::note($r, 7, $key).'sus', self::note($r, 7, $key), $to],
        };
    }

    /** "D - Bm, A/C# G" to ['D', 'Bm', 'A/C#', 'G']. */
    public static function parseCustom(string $text): array
    {
        return array_values(array_filter(preg_split('/[\s,\-–›>|]+/u', $text), fn ($c) => $c !== ''));
    }

    /**
     * @param  array{from?:?string, into:string, style:string, custom?:string, forTitle?:?string, forKey?:?string}  $t
     * @return array{from:string, to:string, into:string, chords:list<string>, stale:bool, lost:bool}
     */
    public static function resolve(array $a, array $b, array $t): array
    {
        $names = array_column($b['sections'], 0);
        $index = array_search($t['into'], $names, true);
        $vi = $index === false ? 0 : $index;

        $from = $t['from'] ?? self::lastChord($a);
        $to = self::firstChord($b, $vi);
        $custom = $t['style'] === 'custom';

        return [
            'from' => $from,
            'to' => $to,
            'into' => $names[$vi],
            'chords' => $custom ? self::parseCustom($t['custom'] ?? '') : self::suggest($from, $to, $t['style'], $b['key']),
            // custom chords were written for one song in one key; flag them if the next song changed
            'stale' => $custom && ! empty($t['forTitle']) && ($t['forTitle'] !== $b['title'] || $t['forKey'] !== $b['key']),
            // the section was renamed or the new next song doesn't have it: fall back to its first
            'lost' => $t['into'] !== $names[$vi],
        ];
    }
}
