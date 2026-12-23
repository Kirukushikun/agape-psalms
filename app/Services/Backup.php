<?php

namespace App\Services;

use App\Enums\RequestStatus;
use App\Enums\SectionType;
use App\Enums\Stem;
use App\Exceptions\InvalidBackup;
use App\Models\Activity;
use App\Models\LeaderKey;
use App\Models\Setlist;
use App\Models\SetlistSong;
use App\Models\SetlistTransition;
use App\Models\Song;
use App\Models\SongRequest;
use App\Models\Track;
use App\Models\User;
use App\Support\Revisions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * One file with every song (chart, key, tempo, sung order, leaders' keys) and every setlist (its songs
 * in order, keys, leaders, transitions). Practice tracks are audio, far too big for the everyday file, so they
 * stay out of it. The "with tracks" download is a zip of this same file plus the audio (see BackupArchive); its
 * `tracks` list says which stems belong to which song.
 *
 * People are written by name and email, never by id, so a backup can go into a fresh install: whoever is
 * on the team there is matched, and anyone who is not is left out rather than invented.
 *
 * Restoring never deletes: a song or setlist that is not in the file is left alone.
 */
class Backup
{
    public const FORMAT = 1;

    private const MAX_BYTES = 25 * 1024 * 1024;

    /** What a stem may say it is. It is only ever served back with this type from a private disk. */
    public const AUDIO = ['audio/ogg', 'audio/opus', 'audio/mpeg', 'audio/mp3', 'audio/mp4', 'audio/aac', 'audio/wav', 'audio/x-wav', 'audio/webm', 'audio/flac'];

    public function __construct(private SongBook $book) {}

    // ---- out -----------------------------------------------------------------------------------

    /** @return array<string,mixed> */
    public function export(): array
    {
        $songs = Song::with(['sections.lines', 'leaderKeys.user'])->orderBy('title')->orderBy('id')->get();
        $setlists = Setlist::with(['leader', 'items.song', 'items.leader', 'items.transition.writtenFor'])->orderBy('service_date')->orderBy('id')->get();

        return [
            'app' => 'agape-psalms',
            'format' => self::FORMAT,
            'exported_at' => now()->toIso8601String(),
            'songs' => $songs->map(fn (Song $s) => [
                'slug' => $s->slug, 'title' => $s->title, 'artist' => $s->artist, 'key' => $s->key,
                'tempo_bpm' => $s->tempo_bpm, 'time_signature' => $s->time_signature, 'arrangement' => $s->arrangement,
                'chart' => $s->sections->map(fn ($sec) => ['type' => $sec->type->value, 'lines' => $sec->lines->pluck('text')->all()])->all(),
                'leader_keys' => $s->leaderKeys->filter(fn ($lk) => $lk->user)->map(fn ($lk) => [
                    'person' => $this->person($lk->user), 'key' => $lk->key, 'last_used_at' => $lk->last_used_at?->toIso8601String(),
                ])->values()->all(),
            ])->all(),
            'setlists' => $setlists->map(fn (Setlist $l) => [
                'name' => $l->name, 'date' => $l->service_date->toDateString(), 'leader' => $this->person($l->leader),
                'songs' => $l->items->map(fn (SetlistSong $it) => [
                    'song' => $it->song->slug, 'key' => $it->key_override, 'leader' => $this->person($it->leader),
                    'transition' => $it->transition ? [
                        'from_chord' => $it->transition->from_chord, 'into_section' => $it->transition->into_section,
                        'style' => $it->transition->style, 'custom_chords' => $it->transition->custom_chords,
                        'for_song' => $it->transition->writtenFor?->slug, 'for_key' => $it->transition->written_for_key,
                    ] : null,
                ])->all(),
            ])->all(),
        ];
    }

    public function filename(bool $withTracks = false): string
    {
        return 'agape-psalms-backup'.($withTracks ? '-with-tracks-' : '-').now()->format('Y-m-d').($withTracks ? '.zip' : '.json');
    }

    /**
     * The finished practice tracks: only a full set of stems whose files are really there. `meta` goes into the
     * file; each stem's `path` is where the audio is on disk (never written to the file).
     *
     * @return list<array{meta: array<string,mixed>, stems: list<array{stem:string, mime:string, size:int, path:string}>}>
     */
    public function trackSets(): array
    {
        $disk = Storage::disk(SongRequests::DISK);
        $order = array_map(fn (Stem $s) => $s->value, Stem::cases());

        return SongRequest::with(['songs', 'tracks'])->where('status', RequestStatus::Ready)->orderBy('id')->get()
            ->filter(fn (SongRequest $r) => $r->tracks->count() === count($order) && $r->tracks->every(fn ($t) => $disk->exists($t->path)))
            ->map(fn (SongRequest $r) => [
                'meta' => [
                    'title' => $r->title, 'artist' => $r->artist, 'song' => $r->songs->first()?->slug, 'songs' => $r->songs->pluck('slug')->all(), 'source' => $r->source, 'link' => $r->link,
                    'detected_key' => $r->detected_key, 'tempo_bpm' => $r->tempo_bpm, 'beat_offset' => $r->beat_offset,
                    'chords' => $r->chords, 'practice' => $r->practice,
                ],
                'stems' => $r->tracks->sortBy(fn ($t) => array_search($t->stem->value, $order, true))->map(fn ($t) => [
                    'stem' => $t->stem->value, 'mime' => $t->mime ?: 'audio/mpeg', 'size' => (int) $disk->size($t->path), 'path' => $disk->path($t->path),
                ])->values()->all(),
            ])->values()->all();
    }

    /** @return array{name:string, email:?string}|null */
    private function person(?User $u): ?array
    {
        return $u ? ['name' => $u->name, 'email' => $u->email] : null;
    }

    // ---- in: read and check ------------------------------------------------------------------------

    /**
     * Turn the file's text into data, or say what is wrong with it. Nothing is written here.
     *
     * @return array<string,mixed>
     */
    public function parse(string $json): array
    {
        if (strlen($json) > self::MAX_BYTES) {
            throw new InvalidBackup('That file is too big to be a backup of songs and setlists.');
        }
        $data = json_decode($json, true);
        if (! is_array($data) || ($data['app'] ?? null) !== 'agape-psalms') {
            throw new InvalidBackup('That is not an Agape Psalms backup file.');
        }
        if ((int) ($data['format'] ?? 0) > self::FORMAT) {
            throw new InvalidBackup('That backup was made by a newer version of the app. Update the app first.');
        }

        $person = ['nullable', 'array'];
        $key = ['nullable', 'string', 'regex:/^[A-G][#b]?m?$/'];
        $v = Validator::make($data, [
            'format' => ['required', 'integer', 'min:1'],
            'songs' => ['present', 'array', 'max:5000'],
            'songs.*.slug' => ['required', 'string', 'max:120', 'regex:/^[a-z0-9]+(-[a-z0-9]+)*$/', 'distinct'],
            'songs.*.title' => ['required', 'string', 'max:200'],
            'songs.*.artist' => ['nullable', 'string', 'max:200'],
            'songs.*.key' => ['required', 'string', 'regex:/^[A-G][#b]?m?$/'],
            'songs.*.tempo_bpm' => ['nullable', 'integer', 'min:20', 'max:400'],
            'songs.*.time_signature' => ['nullable', 'string', 'max:10'],
            'songs.*.arrangement' => ['nullable', 'array', 'max:40'],
            'songs.*.arrangement.*' => ['integer', 'min:0', 'max:200'],
            'songs.*.chart' => ['present', 'array', 'max:60'],
            'songs.*.chart.*.type' => ['required', Rule::enum(SectionType::class)],
            'songs.*.chart.*.lines' => ['present', 'array', 'max:400'],
            'songs.*.chart.*.lines.*' => ['string', 'max:600'],
            'songs.*.leader_keys' => ['nullable', 'array', 'max:200'],
            'songs.*.leader_keys.*.person' => $person,
            'songs.*.leader_keys.*.person.name' => ['required_with:songs.*.leader_keys.*.person', 'string', 'max:120'],
            'songs.*.leader_keys.*.person.email' => ['nullable', 'string', 'max:190'],
            'songs.*.leader_keys.*.key' => ['required', 'string', 'regex:/^[A-G][#b]?m?$/'],
            'songs.*.leader_keys.*.last_used_at' => ['nullable', 'date'],
            'setlists' => ['present', 'array', 'max:3000'],
            'setlists.*.name' => ['required', 'string', 'max:60'],
            'setlists.*.date' => ['required', 'date_format:Y-m-d'],
            'setlists.*.leader' => $person,
            'setlists.*.leader.name' => ['required_with:setlists.*.leader', 'string', 'max:120'],
            'setlists.*.leader.email' => ['nullable', 'string', 'max:190'],
            'setlists.*.songs' => ['present', 'array', 'max:100'],
            'setlists.*.songs.*.song' => ['required', 'string', 'max:120'],
            'setlists.*.songs.*.key' => $key,
            'setlists.*.songs.*.leader' => $person,
            'setlists.*.songs.*.leader.name' => ['required_with:setlists.*.songs.*.leader', 'string', 'max:120'],
            'setlists.*.songs.*.leader.email' => ['nullable', 'string', 'max:190'],
            'setlists.*.songs.*.transition' => ['nullable', 'array'],
            'setlists.*.songs.*.transition.from_chord' => ['nullable', 'string', 'max:12'],
            'setlists.*.songs.*.transition.into_section' => ['required_with:setlists.*.songs.*.transition', 'string', 'max:60'],
            'setlists.*.songs.*.transition.style' => ['required_with:setlists.*.songs.*.transition', Rule::in(array_merge(array_column(TransitionResolver::STYLES, 0), ['custom']))],
            'setlists.*.songs.*.transition.custom_chords' => ['nullable', 'string', 'max:200'],
            'setlists.*.songs.*.transition.for_song' => ['nullable', 'string', 'max:120'],
            'setlists.*.songs.*.transition.for_key' => $key,
            // practice tracks (only in the zip): what each set is, and which file in the zip is each stem
            'tracks' => ['nullable', 'array', 'max:2000'],
            'tracks.*.title' => ['required', 'string', 'max:200'],
            'tracks.*.artist' => ['nullable', 'string', 'max:200'],
            'tracks.*.song' => ['nullable', 'string', 'max:120'],
            'tracks.*.source' => ['nullable', Rule::in(['upload', 'link', 'stems'])],
            'tracks.*.link' => ['nullable', 'string', 'max:255'],
            'tracks.*.detected_key' => $key,
            'tracks.*.tempo_bpm' => ['nullable', 'integer', 'min:20', 'max:400'],
            'tracks.*.beat_offset' => ['nullable', 'numeric', 'min:0', 'max:10'],
            'tracks.*.chords' => ['nullable', 'array', 'max:1500'],
            'tracks.*.chords.*.s' => ['required', 'numeric', 'min:0', 'max:36000'],
            'tracks.*.chords.*.e' => ['required', 'numeric', 'min:0', 'max:36000'],
            'tracks.*.chords.*.c' => ['required', 'string', 'regex:/^[A-G][#b]?m?$/'],
            'tracks.*.practice' => ['nullable', 'array'],
            'tracks.*.practice.lines' => ['nullable', 'array', 'max:400'],
            'tracks.*.practice.lines.*.text' => ['present', 'string', 'max:600'],
            'tracks.*.practice.lines.*.t' => ['present', 'nullable', 'numeric', 'min:0', 'max:36000'],
            'tracks.*.practice.marks' => ['nullable', 'array', 'max:60'],
            'tracks.*.practice.marks.*.type' => ['required', Rule::enum(SectionType::class)],
            'tracks.*.practice.marks.*.at' => ['required', 'integer', 'min:0', 'max:400'],
            'tracks.*.practice.marks.*.t' => ['nullable', 'numeric', 'min:0', 'max:36000'],
            'tracks.*.stems' => ['required', 'array', 'size:'.count(Stem::cases())],
            'tracks.*.stems.*.stem' => ['required', Rule::enum(Stem::class)],
            'tracks.*.stems.*.mime' => ['required', Rule::in(self::AUDIO)],
            'tracks.*.stems.*.size' => ['required', 'integer', 'min:1'],
            'tracks.*.stems.*.file' => ['required', 'string', 'regex:/^tracks\/\d{1,5}\/(vocals|drums|bass|guitar|piano|other)$/'],
        ]);
        if ($v->fails()) {
            throw new InvalidBackup($this->say($v->errors()->keys()[0], $data));
        }

        // every setlist song must be a song in the file or one already here: a missing one means a damaged file
        $inFile = array_column($data['songs'], 'slug');
        $here = Song::pluck('slug')->all();
        foreach ($data['setlists'] as $l) {
            foreach ($l['songs'] as $it) {
                if (! in_array($it['song'], $inFile, true) && ! in_array($it['song'], $here, true)) {
                    throw new InvalidBackup("The setlist \"{$l['name']}\" uses a song (\"{$it['song']}\") that is not in the file.");
                }
            }
        }

        // a track set is the whole six or it is nothing: the mixer needs all of them
        $all = array_map(fn (Stem $s) => $s->value, Stem::cases());
        foreach ($data['tracks'] ?? [] as $t) {
            $have = array_column($t['stems'], 'stem');
            sort($have);
            $want = $all;
            sort($want);
            if ($have !== $want || count(array_unique(array_column($t['stems'], 'file'))) !== count($all)) {
                throw new InvalidBackup("The tracks for \"{$t['title']}\" are not a full set of six stems.");
            }
        }

        return $data;
    }

    /** "songs.3.chart.0.type" -> 'Song 4 ("Amazing Grace") has something wrong in chart > 1 > type.' */
    private function say(string $key, array $data): string
    {
        if (! preg_match('/^(songs|setlists|tracks)\.(\d+)\.?(.*)$/', $key, $m)) {
            return 'The file looks damaged.';
        }
        $item = $data[$m[1]][(int) $m[2]] ?? [];
        $name = is_array($item) ? ($item['title'] ?? $item['name'] ?? null) : null;
        $where = ['songs' => 'Song ', 'setlists' => 'Setlist ', 'tracks' => 'Track set '][$m[1]].($m[2] + 1).(is_string($name) && $name !== '' ? " (\"{$name}\")" : '');
        $field = collect(explode('.', $m[3]))->filter(fn ($p) => $p !== '')->map(fn ($p) => ctype_digit($p) ? (string) ($p + 1) : $p)->implode(' > ');

        return "The file looks damaged: {$where} has something wrong".($field ? " in {$field}" : '').'.';
    }

    /**
     * What restoring this file would do, without doing it.
     *
     * @return array{made:?string, songs:int, songs_new:int, songs_here:int, setlists:int, setlists_new:int, setlists_here:int, people_missing:int, tracks:int, tracks_new:int, tracks_here:int, tracks_bytes:int}
     */
    public function preview(array $data, bool $hasAudio = false): array
    {
        $here = Song::pluck('slug')->flip();
        $songsHere = count(array_filter($data['songs'], fn ($s) => isset($here[$s['slug']])));
        $listsHere = count(array_filter($data['setlists'], fn ($l) => $this->findSetlist($l)));

        $users = $this->people();
        $missing = [];
        $note = function (?array $p) use (&$missing, $users) {
            if ($p && ! $this->resolve($p, $users)) {
                $missing[strtolower($p['email'] ?? $p['name'])] = true;
            }
        };
        foreach ($data['songs'] as $s) {
            foreach ($s['leader_keys'] ?? [] as $lk) {
                $note($lk['person'] ?? null);
            }
        }
        foreach ($data['setlists'] as $l) {
            $note($l['leader'] ?? null);
            foreach ($l['songs'] as $it) {
                $note($it['leader'] ?? null);
            }
        }

        // practice tracks count only when the audio really came with the file (a zip)
        $sets = $hasAudio ? ($data['tracks'] ?? []) : [];
        $bySlug = Song::pluck('id', 'slug');
        $setsHere = count(array_filter($sets, fn ($t) => ($r = $this->findRequest($t, $this->songIdsOf($t, $bySlug))) && $r->tracks()->count() === count(Stem::cases())));
        $bytes = array_sum(array_map(fn ($t) => array_sum(array_column($t['stems'], 'size')), $sets));

        return [
            'tracks' => count($sets), 'tracks_new' => count($sets) - $setsHere, 'tracks_here' => $setsHere, 'tracks_bytes' => (int) $bytes,
            'made' => $data['exported_at'] ?? null,
            'songs' => count($data['songs']), 'songs_new' => count($data['songs']) - $songsHere, 'songs_here' => $songsHere,
            'setlists' => count($data['setlists']), 'setlists_new' => count($data['setlists']) - $listsHere, 'setlists_here' => $listsHere,
            'people_missing' => count($missing),
        ];
    }

    // ---- in: write ---------------------------------------------------------------------------------

    /**
     * Put the file's songs and setlists into the app, all or nothing.
     *
     * @param  bool  $replace  false: what is already here stays exactly as it is. true: a song with the same
     *                         address and a setlist with the same name and date take the backup's version.
     * @param  \ZipArchive|null  $zip  the opened zip when the file came with audio: its practice tracks are restored too
     * @return array{songs_added:int, songs_replaced:int, songs_kept:int, setlists_added:int, setlists_replaced:int, setlists_kept:int, tracks_added:int, tracks_replaced:int, tracks_kept:int}
     */
    public function restore(array $data, bool $replace, ?User $by = null, ?\ZipArchive $zip = null): array
    {
        $by ??= auth()->user();
        $users = $this->people();
        $out = ['songs_added' => 0, 'songs_replaced' => 0, 'songs_kept' => 0, 'setlists_added' => 0, 'setlists_replaced' => 0, 'setlists_kept' => 0, 'tracks_added' => 0, 'tracks_replaced' => 0, 'tracks_kept' => 0];
        $changed = [];   // things people may be looking at right now
        $staged = [];    // audio written next to its place, moved in once the database has agreed
        $fresh = [];     // folders of requests made by this restore: removed again if it fails

        try {
            DB::transaction(function () use ($data, $replace, $by, $users, $zip, &$out, &$changed, &$staged, &$fresh) {
                foreach ($data['songs'] as $s) {
                    $song = Song::firstWhere('slug', $s['slug']);
                    if ($song && ! $replace) {
                        $out['songs_kept']++;

                        continue;
                    }

                    $sections = array_map(fn ($c) => ['type' => $c['type'], 'lines' => $c['lines']], $s['chart']);
                    $arrangement = $s['arrangement'] ?? null;
                    if ($arrangement && count(array_filter($arrangement, fn ($i) => $i >= count($sections))) > 0) {
                        $arrangement = null;   // points at sections that are not there
                    }
                    $fields = [
                        'title' => $s['title'], 'artist' => $s['artist'] ?? '', 'key' => $s['key'],
                        'tempo_bpm' => $s['tempo_bpm'] ?? null, 'time_signature' => $s['time_signature'] ?? null, 'arrangement' => $arrangement,
                    ];
                    if ($song) {
                        $song->update($fields);
                        $out['songs_replaced']++;
                        $changed[] = ['song', $song];
                    } else {
                        $song = Song::create($fields + ['slug' => $s['slug'], 'created_by' => $by?->id]);
                        $out['songs_added']++;
                    }
                    $this->book->replaceChart($song, $sections, announce: false);

                    foreach ($s['leader_keys'] ?? [] as $lk) {
                        if ($id = $this->resolve($lk['person'] ?? null, $users)) {
                            LeaderKey::updateOrCreate(['song_id' => $song->id, 'user_id' => $id], ['key' => $lk['key'], 'last_used_at' => $lk['last_used_at'] ?? null]);
                        }
                    }
                }

                $bySlug = Song::pluck('id', 'slug');   // after the songs above, so setlists can point at them
                foreach ($data['setlists'] as $l) {
                    $list = $this->findSetlist($l);
                    if ($list && ! $replace) {
                        $out['setlists_kept']++;

                        continue;
                    }

                    $fields = ['name' => $l['name'], 'service_date' => $l['date'], 'leader_user_id' => $this->resolve($l['leader'] ?? null, $users)];
                    if ($list) {
                        $list->update($fields);
                        $list->items()->get()->each->delete();   // their transitions go with them
                        $out['setlists_replaced']++;
                        $changed[] = ['setlist', $list];
                    } else {
                        $list = Setlist::create($fields + ['created_by' => $by?->id]);
                        $out['setlists_added']++;
                    }

                    $seen = [];
                    foreach ($l['songs'] as $it) {
                        $songId = $bySlug[$it['song']] ?? null;
                        if (! $songId || isset($seen[$songId])) {
                            continue;   // a song can be in a setlist once
                        }
                        $seen[$songId] = true;
                        $item = SetlistSong::create([
                            'setlist_id' => $list->id, 'song_id' => $songId, 'position' => count($seen) - 1,
                            'key_override' => $it['key'] ?? null, 'leader_user_id' => $this->resolve($it['leader'] ?? null, $users),
                        ]);
                        if ($t = $it['transition'] ?? null) {
                            SetlistTransition::create([
                                'setlist_song_id' => $item->id, 'from_chord' => $t['from_chord'] ?? null, 'into_section' => $t['into_section'],
                                'style' => $t['style'], 'custom_chords' => $t['custom_chords'] ?? null,
                                'written_for_song_id' => isset($t['for_song']) ? ($bySlug[$t['for_song']] ?? null) : null,
                                'written_for_key' => $t['for_key'] ?? null,
                            ]);
                        }
                    }
                }

                if ($zip) {
                    $this->restoreTracks($data['tracks'] ?? [], $zip, $replace, $by, $bySlug->all(), $out, $staged, $fresh);
                }
            });
        } catch (\Throwable $e) {
            $disk = Storage::disk(SongRequests::DISK);
            foreach ($staged as [$tmp]) {
                $disk->delete($tmp);
            }
            foreach ($fresh as $dir) {
                $disk->deleteDirectory($dir);
            }

            throw $e;
        }

        // the database has agreed: put the audio where the app looks for it
        $disk = Storage::disk(SongRequests::DISK);
        foreach ($staged as [$tmp, $final]) {
            $disk->delete($final);
            $disk->move($tmp, $final);
        }

        // only what already existed can be on someone's screen; new things have no watchers
        foreach ($changed as [$type, $model]) {
            Revisions::bump($type, $model->id, $type === 'song' ? $model->title : $model->name);
        }
        Activity::record('backup.restored', null, $out + ['replace' => $replace], $by?->id);

        return $out;
    }

    /**
     * Practice tracks: a finished set already here is kept (or replaced); otherwise the request is made or completed.
     * Audio goes to "<stem>.restoring" first and is moved into place only after the transaction commits, so a failure
     * leaves the old audio untouched and no half-written files.
     *
     * @param  list<array<string,mixed>>  $sets
     * @param  array<string,int>  $bySlug
     */
    private function restoreTracks(array $sets, \ZipArchive $zip, bool $replace, ?User $by, array $bySlug, array &$out, array &$staged, array &$fresh): void
    {
        foreach ($sets as $t) {
            $songIds = $this->songIdsOf($t, $bySlug);
            $req = $this->findRequest($t, $songIds);
            $whole = $req && $req->tracks()->count() === count(Stem::cases());
            if ($whole && ! $replace) {
                $out['tracks_kept']++;

                continue;
            }

            $fields = [
                'title' => $t['title'], 'artist' => $t['artist'] ?? null, 'source' => $t['source'] ?? 'stems', 'link' => $t['link'] ?? null,
                'detected_key' => $t['detected_key'] ?? null, 'tempo_bpm' => $t['tempo_bpm'] ?? null, 'beat_offset' => $t['beat_offset'] ?? null,
                'chords' => $t['chords'] ?? null, 'practice' => $t['practice'] ?? null,
                'status' => RequestStatus::Ready, 'progress' => 100, 'failed_reason' => null, 'claimed_by' => null, 'claimed_at' => null,
            ];
            if ($req) {
                $req->update($fields);
                $out['tracks_replaced']++;
            } else {
                $req = SongRequest::create($fields + ['requested_by' => $by?->id]);
                $fresh[] = "tracks/r{$req->id}";
                $out['tracks_added']++;
            }
            if ($songIds) {
                $req->songs()->syncWithoutDetaching($songIds);
            }

            foreach ($t['stems'] as $s) {
                $final = "tracks/r{$req->id}/{$s['stem']}";
                $tmp = $final.'.restoring';
                $staged[] = [$tmp, $final];   // listed before it is written: a half-written file is cleaned up too
                $bytes = $this->copyStem($zip, $s['file'], $tmp);
                Track::updateOrCreate(['song_request_id' => $req->id, 'stem' => $s['stem']], ['path' => $final, 'size' => $bytes, 'mime' => $s['mime']]);
            }
        }
    }

    /** Stream one file of the zip onto the private disk. Reads at most the size the zip declares, and checks it came out whole. */
    private function copyStem(\ZipArchive $zip, string $entry, string $to): int
    {
        $declared = (int) ($zip->statName($entry)['size'] ?? 0);
        $in = $zip->getStream($entry);
        if (! $in || $declared < 1) {
            throw new InvalidBackup("The zip is missing {$entry}.");
        }
        $disk = Storage::disk(SongRequests::DISK);
        $disk->makeDirectory(dirname($to));
        $out = fopen($disk->path($to), 'wb');
        $bytes = stream_copy_to_stream($in, $out, $declared + 1);
        fclose($out);
        fclose($in);
        if ($bytes !== $declared) {
            throw new InvalidBackup("The zip is damaged: {$entry} is not the size it should be.");
        }

        return $bytes;
    }

    /** The ids of the songs a track set is given to ("songs", or the older single "song"). @return list<int> */
    private function songIdsOf(array $t, $bySlug): array
    {
        return collect($t['songs'] ?? (isset($t['song']) ? [$t['song']] : []))->map(fn ($slug) => $bySlug[$slug] ?? null)->filter()->unique()->values()->all();
    }

    /** The request these tracks belong to: the song's own, else one with the same title that no song claims. */
    private function findRequest(array $t, array $songIds): ?SongRequest
    {
        return ($songIds ? SongRequest::whereHas('songs', fn ($q) => $q->whereIn('songs.id', $songIds))->whereRaw('lower(title) = ?', [mb_strtolower($t['title'])])->first() : null)
            ?? SongRequest::doesntHave('songs')->whereRaw('lower(title) = ?', [mb_strtolower($t['title'])])->first();
    }

    // ---- helpers ------------------------------------------------------------------------------------

    private function findSetlist(array $l): ?Setlist
    {
        return Setlist::where('name', $l['name'])->whereDate('service_date', $l['date'])->first();
    }

    /** @return array{email: array<string,int>, name: array<string,int>} */
    private function people(): array
    {
        $users = User::all(['id', 'name', 'email']);

        return [
            'email' => $users->filter(fn ($u) => $u->email)->mapWithKeys(fn ($u) => [mb_strtolower($u->email) => $u->id])->all(),
            'name' => $users->mapWithKeys(fn ($u) => [mb_strtolower($u->name) => $u->id])->all(),
        ];
    }

    /** The team member this person is: by email first, then by name. Null when they are not on this team. */
    private function resolve(?array $p, array $users): ?int
    {
        if (! $p) {
            return null;
        }

        return ($p['email'] ?? null ? ($users['email'][mb_strtolower($p['email'])] ?? null) : null) ?? $users['name'][mb_strtolower($p['name'])] ?? null;
    }
}
