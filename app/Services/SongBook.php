<?php

namespace App\Services;

use App\Enums\SectionType;
use App\Models\Song;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Reads and writes a song's chart. The chart is a list of sections, each with ChordPro lines.
 * Verse numbers are worked out from position here, so inserting a verse renumbers the later ones.
 */
class SongBook
{
    /** @return list<array{type: SectionType, label: string, lines: list<string>}> */
    public function chart(Song $song): array
    {
        $verse = 0;

        return $song->sections()->with('lines')->get()->map(function ($s) use (&$verse) {
            $label = $s->type === SectionType::Verse ? 'Verse '.++$verse : $s->type->label();

            return ['type' => $s->type, 'label' => $label, 'lines' => $s->lines->pluck('text')->all()];
        })->all();
    }

    /**
     * Replace the whole chart. A section may have no lines (an empty slot in the editor); it is kept
     * so a verse the person has just added is not lost between saves.
     *
     * @param  list<array{type: SectionType|string, lines: list<string>}>  $sections
     */
    public function replaceChart(Song $song, array $sections): void
    {
        DB::transaction(function () use ($song, $sections) {
            $song->sections()->delete();   // lines go with them (cascade)
            foreach (array_values($sections) as $i => $s) {
                $type = $s['type'] instanceof SectionType ? $s['type'] : SectionType::from($s['type']);
                $section = $song->sections()->create(['position' => $i, 'type' => $type]);
                foreach (array_values($s['lines']) as $j => $text) {
                    $section->lines()->create(['position' => $j, 'text' => $text]);
                }
            }
            $song->update(['lyrics' => ChordPro::plain(array_map(fn ($s) => ['lines' => $s['lines']], $sections))]);
            $song->touch();   // phones keeping a setlist compare this to know their copy is old
        });
    }

    /**
     * Make a song. $meta has title and optionally artist, key, tempo, time.
     *
     * @param  array<string,string|null>  $meta
     * @param  list<array{type: SectionType|string, lines: list<string>}>  $sections
     */
    public function create(array $meta, array $sections, ?User $by = null): Song
    {
        return DB::transaction(function () use ($meta, $sections, $by) {
            $held = Song::where('listed', false)->whereRaw('lower(title) = ?', [mb_strtolower(trim($meta['title']))])->first();
            $key = $meta['key'] ?? null;
            if (! $key || Chords::index($key) === null) {
                $key = ChordPro::guessKey(array_map(fn ($s) => ['lines' => $s['lines']], $sections)) ?? 'G';
            }
            $tempo = isset($meta['tempo']) && ctype_digit((string) $meta['tempo']) ? (int) $meta['tempo'] : null;

            $fields = [
                'title' => $meta['title'],
                'artist' => $meta['artist'] ?? '',
                'key' => $key,
                'tempo_bpm' => $tempo,
                'time_signature' => $meta['time'] ?? null,
                'listed' => true,
            ];
            // a song that only holds split tracks becomes this Library song, tracks and all
            $song = $held ? tap($held)->update($fields) : Song::create($fields + ['slug' => $this->slugFor($meta['title']), 'created_by' => $by?->id]);
            $this->replaceChart($song, $sections);

            return $song;
        });
    }

    /** A song that only holds split tracks: title and artist, no chart, not in the Library. */
    public function createUnlisted(string $title, string $artist, ?User $by = null): Song
    {
        return Song::create([
            'slug' => $this->slugFor($title), 'title' => $title, 'artist' => $artist,
            'key' => 'G', 'listed' => false, 'created_by' => $by?->id,
        ]);
    }

    /** Export as ChordPro text. */
    public function export(Song $song): string
    {
        return ChordPro::render([
            'meta' => array_filter([
                'title' => $song->title, 'artist' => $song->artist, 'key' => $song->key,
                'tempo' => $song->tempo_bpm, 'time' => $song->time_signature,
            ], fn ($v) => $v !== null && $v !== ''),
            'sections' => array_map(fn ($s) => ['type' => $s['type'], 'lines' => $s['lines']], $this->chart($song)),
        ]);
    }

    /**
     * The editor works on one flat list of lines plus section markers {type, at}. Turn that into sections.
     * Two markers at the same line give an empty section; lines before the first marker become a verse.
     *
     * @param  list<string>  $lines
     * @param  list<array{type:string, at:int}>  $marks
     * @return list<array{type: string, lines: list<string>}>
     */
    public function fromFlat(array $lines, array $marks): array
    {
        usort($marks, fn ($a, $b) => $a['at'] <=> $b['at']);
        $sections = [];
        $first = $marks[0]['at'] ?? count($lines);
        if ($first > 0) {
            $sections[] = ['type' => 'verse', 'lines' => array_slice($lines, 0, $first)];
        }
        foreach ($marks as $k => $m) {
            $end = $marks[$k + 1]['at'] ?? count($lines);
            $sections[] = ['type' => $m['type'], 'lines' => array_slice($lines, $m['at'], max(0, $end - $m['at']))];
        }

        return $sections;
    }

    /** @return array{lines: list<string>, marks: list<array{type:string, at:int}>} the inverse of fromFlat */
    public function toFlat(array $chart): array
    {
        $lines = [];
        $marks = [];
        foreach ($chart as $s) {
            $marks[] = ['type' => $s['type']->value, 'at' => count($lines)];
            array_push($lines, ...$s['lines']);
        }

        return compact('lines', 'marks');
    }

    private function slugFor(string $title): string
    {
        $base = Str::slug($title) ?: 'song';
        $slug = $base;
        for ($n = 2; Song::where('slug', $slug)->exists(); $n++) {
            $slug = "{$base}-{$n}";
        }

        return $slug;
    }
}
