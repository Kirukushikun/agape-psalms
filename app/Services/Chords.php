<?php

namespace App\Services;

/**
 * ChordPro line parsing and transposing. A line is lyrics with chords in brackets:
 * "[G]Amazing [G7]grace! How [C]sweet". Pure functions, so they are easy to test and
 * survive unchanged into the real build.
 */
class Chords
{
    public const SHARP = ['C', 'C#', 'D', 'D#', 'E', 'F', 'F#', 'G', 'G#', 'A', 'A#', 'B'];

    public const FLAT = ['C', 'Db', 'D', 'Eb', 'E', 'F', 'Gb', 'G', 'Ab', 'A', 'Bb', 'B'];

    /** Keys that are written with flats. */
    public const FLAT_KEYS = ['F', 'Bb', 'Eb', 'Ab', 'Db', 'Gb', 'Dm', 'Gm'];

    public static function index(string $note): ?int
    {
        if (strlen($note) > 1 && str_ends_with($note, 'm')) {
            $note = substr($note, 0, -1);      // a minor key ("Am") has the same tonic as its root
        }
        $i = array_search($note, self::SHARP, true);
        if ($i === false) {
            $i = array_search($note, self::FLAT, true);
        }

        return $i === false ? null : $i;
    }

    public static function prefersFlats(string $key): bool
    {
        return in_array($key, self::FLAT_KEYS, true);
    }

    /** Semitones from one key to another, 0 to 11. */
    public static function steps(string $from, string $to): int
    {
        return (self::index($to) - self::index($from) + 12) % 12;
    }

    /** Move a key by some semitones, spelled for that key. */
    public static function shiftKey(string $key, int $by): string
    {
        $m = strlen($key) > 1 && str_ends_with($key, 'm') ? 'm' : '';
        $i = ((self::index($key) ?? 0) + $by % 12 + 12) % 12;
        if ($m) {
            return self::keyChoices('Am')[$i];   // minor keys: the usual spelling (Bbm, not A#m)
        }
        $flats = self::prefersFlats($key) || in_array(self::FLAT[$i], self::FLAT_KEYS, true);

        return ($flats ? self::FLAT : self::SHARP)[$i].$m;
    }

    /** The twelve keys a song can be moved to, spelled the usual way (minor keys when the song is minor). */
    public static function keyChoices(string $key): array
    {
        $minor = strlen($key) > 1 && str_ends_with($key, 'm');

        return $minor
            ? ['Cm', 'C#m', 'Dm', 'Ebm', 'Em', 'Fm', 'F#m', 'Gm', 'G#m', 'Am', 'Bbm', 'Bm']
            : ['C', 'Db', 'D', 'Eb', 'E', 'F', 'F#', 'G', 'Ab', 'A', 'Bb', 'B'];
    }

    /** Transpose a chord symbol ("D/F#", "Bbm7"): both the root and any bass note move. */
    public static function transpose(string $chord, int $steps, bool $flats = false): string
    {
        $names = $flats ? self::FLAT : self::SHARP;

        return preg_replace_callback('/[A-G][#b]?/', function ($m) use ($steps, $names) {
            $i = self::index($m[0]);

            return $i === null ? $m[0] : $names[(($i + $steps) % 12 + 12) % 12];
        }, $chord);
    }

    /** Transpose every chord in a ChordPro line. */
    public static function transposeLine(string $line, int $steps, bool $flats = false): string
    {
        return preg_replace_callback('/\[([^\]]+)\]/', fn ($m) => '['.self::transpose($m[1], $steps, $flats).']', $line);
    }

    /**
     * Group a line's segments into words, so a line only wraps between words and never inside one
     * ("grace ap|pear" when a chord sits on "pear"). Each word is a list of [chord, text] pieces;
     * spaces stay at the end of the piece before them.
     *
     * @param  list<array{0:string,1:string}>  $segments  from parse()
     * @return list<list<array{0:string,1:string}>>
     */
    public static function words(array $segments): array
    {
        $words = [];
        $word = [];
        foreach ($segments as [$chord, $text]) {
            foreach (preg_split('/(?<= )(?=[^ ])/', $text) as $k => $part) {
                $word[] = [$k === 0 ? $chord : '', $part];
                if (str_ends_with($part, ' ')) {
                    $words[] = $word;
                    $word = [];
                }
            }
        }
        if ($word) {
            $words[] = $word;
        }

        return $words;
    }

    /**
     * Split a ChordPro line into [chord, text] segments; the chord is shown above its text.
     *
     * @return list<array{0:string,1:string}>
     */
    public static function parse(string $line): array
    {
        $out = [];
        $last = 0;
        $chord = '';
        preg_match_all('/\[([^\]]+)\]/', $line, $found, PREG_OFFSET_CAPTURE | PREG_SET_ORDER);

        foreach ($found as $m) {
            $out[] = [$chord, substr($line, $last, $m[0][1] - $last)];
            $chord = $m[1][0];
            $last = $m[0][1] + strlen($m[0][0]);
        }
        $out[] = [$chord, substr($line, $last)];

        return array_values(array_filter($out, fn ($s) => $s[0] !== '' || $s[1] !== ''));
    }
}
