<?php

namespace App\Services;

use App\Enums\SectionType;

/**
 * ChordPro text <-> the chart structure. Pure functions with no database, so they are easy to test.
 *
 * Structure: ['meta' => ['title','artist','key','tempo','time'], 'sections' => [['type' => SectionType, 'lines' => [...]]]].
 * A line is ChordPro ("[G]Amazing [G7]grace"). A chord-only line ("[G]   [C]") is an instrumental line.
 *
 * It reads real ChordPro ({start_of_verse}, {comment: Chorus}) and the usual pasted text: "[Verse 1]"
 * headings, and chords written on their own line above the words.
 */
class ChordPro
{
    private const CHORD = '/^[A-G][#b]?(?:maj|min|dim|aug|sus|add|m|M|\+|-)?\d*(?:(?:sus|add|maj|min|dim|aug|b|#)?\d+)*(?:\/[A-G][#b]?)?$/';

    private const META = [
        'title' => 'title', 't' => 'title',
        'artist' => 'artist', 'a' => 'artist', 'subtitle' => 'artist', 'st' => 'artist',
        'key' => 'key', 'tempo' => 'tempo', 'bpm' => 'tempo', 'time' => 'time',
    ];

    /** @return array{meta: array<string,string>, sections: list<array{type: SectionType, lines: list<string>}>} */
    public static function parse(string $text): array
    {
        $text = preg_replace('/^\xEF\xBB\xBF/', '', $text);
        $rows = preg_split('/\r\n|\r|\n/', $text);
        $meta = [];
        $sections = [];
        $cur = null;      // the section being filled
        $inEnv = false;   // inside {start_of_*} ... {end_of_*}

        $open = function (SectionType $type) use (&$sections, &$cur) {
            $sections[] = ['type' => $type, 'lines' => []];
            $cur = array_key_last($sections);
        };

        for ($i = 0; $i < count($rows); $i++) {
            $row = rtrim($rows[$i]);

            if (preg_match('/^\s*\{\s*([A-Za-z_\-]+)\s*(?::\s*(.*?))?\s*\}\s*$/', $row, $m)) {
                $name = strtolower($m[1]);
                $arg = trim($m[2] ?? '');
                if (isset(self::META[$name])) {
                    $meta[self::META[$name]] = $arg;
                } elseif (preg_match('/^(?:start_of_|so)(.+)$/', $name, $e) && ($t = SectionType::fromWord($e[1]))) {
                    $open($t);
                    $inEnv = true;
                } elseif (preg_match('/^(?:end_of_|eo)(.+)$/', $name)) {
                    $inEnv = false;
                    $cur = null;
                } elseif (in_array($name, ['comment', 'c', 'comment_italic', 'ci', 'comment_box', 'cb'], true) && ($t = self::label($arg))) {
                    $open($t);
                    $inEnv = false;
                }

                continue;
            }

            if (trim($row) === '') {
                if (! $inEnv) {
                    $cur = null;   // a blank line ends an unmarked section
                }

                continue;
            }

            if (! $inEnv && ($t = self::label($row))) {
                $open($t);

                continue;
            }

            // Chords on their own line above the words: fold them into the words.
            if (! str_contains($row, '[') && self::isChordRow($row)) {
                $next = $rows[$i + 1] ?? '';
                if (trim($next) !== '' && ! str_contains($next, '[') && ! self::isChordRow($next) && ! self::label($next) && ! preg_match('/^\s*\{/', $next)) {
                    $row = self::merge($row, rtrim($next));
                    $i++;
                } else {
                    $row = implode('   ', array_map(fn ($c) => "[{$c}]", preg_split('/\s+/', trim($row))));
                }
            }

            if ($cur === null) {
                $open(SectionType::Verse);
            }
            $sections[$cur]['lines'][] = $row;
        }

        return [
            'meta' => $meta,
            'sections' => array_values(array_filter($sections, fn ($s) => $s['lines'] !== [])),
        ];
    }

    /** @param array{meta?: array<string,string>, sections: list<array{type: SectionType, lines: list<string>}>} $chart */
    public static function render(array $chart): string
    {
        $out = [];
        foreach (['title', 'artist', 'key', 'tempo', 'time'] as $k) {
            if (($chart['meta'][$k] ?? '') !== '') {
                $out[] = '{'.$k.': '.$chart['meta'][$k].'}';
            }
        }

        foreach ($chart['sections'] as $s) {
            $out[] = '';
            $d = $s['type']->directive();
            $out[] = "{start_of_{$d}}";
            array_push($out, ...$s['lines']);
            $out[] = "{end_of_{$d}}";
        }

        return implode("\n", $out)."\n";
    }

    /** The words only, with chords removed. Used for searching lyrics. */
    public static function plain(array $sections): string
    {
        $lines = [];
        foreach ($sections as $s) {
            foreach ($s['lines'] as $l) {
                $t = trim(preg_replace('/\[[^\]]*\]/', '', $l));
                if ($t !== '') {
                    $lines[] = $t;
                }
            }
        }

        return implode("\n", $lines);
    }

    /** The first chord's root, as a guess at the key. */
    public static function guessKey(array $sections): ?string
    {
        foreach ($sections as $s) {
            foreach ($s['lines'] as $l) {
                if (preg_match('/\[([A-G][#b]?)/', $l, $m) && Chords::index($m[1]) !== null) {
                    return $m[1];
                }
            }
        }

        return null;
    }

    public static function isChordRow(string $row): bool
    {
        $tokens = preg_split('/\s+/', trim($row), -1, PREG_SPLIT_NO_EMPTY);

        return $tokens !== [] && count(array_filter($tokens, fn ($t) => ! preg_match(self::CHORD, $t))) === 0;
    }

    /** "[Verse 1]", "Chorus:", "(Bridge)" or "Verse 2" on a line by itself. */
    private static function label(string $row): ?SectionType
    {
        if (! preg_match('/^\s*[\[\(\{]?\s*([A-Za-z][A-Za-z \-]*?)\s*\d*\s*[\]\)\}]?\s*:?\s*$/', $row, $m)) {
            return null;
        }

        return SectionType::fromWord($m[1]) !== null && strlen(trim($m[1])) > 1 ? SectionType::fromWord($m[1]) : null;
    }

    /** Put each chord from a chord row into the words at the same column. */
    private static function merge(string $chords, string $words): string
    {
        preg_match_all('/\S+/', $chords, $found, PREG_OFFSET_CAPTURE);
        $at = [];
        foreach ($found[0] as [$chord, $col]) {
            $at[$col] = $chord;
        }
        krsort($at);

        foreach ($at as $col => $chord) {
            if ($col > strlen($words)) {
                $words = str_pad($words, $col);
            }
            $words = substr($words, 0, $col)."[{$chord}]".substr($words, $col);
        }

        return $words;
    }
}
