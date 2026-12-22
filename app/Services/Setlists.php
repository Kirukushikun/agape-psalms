<?php

namespace App\Services;

use App\Models\LeaderKey;
use App\Models\Setlist;
use App\Models\SetlistSong;
use App\Models\SetlistTransition;
use App\Models\Song;
use App\Models\User;
use App\Support\Revisions;
use Illuminate\Support\Facades\DB;

/** Setlists: their songs in order, the key each is played in, and the transitions between them. */
class Setlists
{
    public function __construct(private SongBook $book) {}

    public function addSong(Setlist $setlist, Song $song): ?SetlistSong
    {
        if ($setlist->items()->where('song_id', $song->id)->exists()) {
            return null;
        }

        $item = $setlist->items()->create(['song_id' => $song->id, 'position' => ($setlist->items()->max('position') ?? -1) + 1]);
        $this->changed($setlist);

        return $item;
    }

    /** Tell the phones this setlist is different now (see Revisions). */
    private function changed(Setlist $setlist): void
    {
        Revisions::bump('setlist', $setlist->id, $setlist->name);
    }

    public function removeSong(SetlistSong $item): void
    {
        $setlist = $item->setlist;
        DB::transaction(function () use ($item, $setlist) {
            $item->delete();   // its transition goes with it
            $this->renumber($setlist);
        });
        $this->changed($setlist);
    }

    /** Move an item to a 0-based position. */
    public function move(Setlist $setlist, int $itemId, int $to): void
    {
        DB::transaction(function () use ($setlist, $itemId, $to) {
            $ids = $setlist->items()->pluck('id')->all();
            $from = array_search($itemId, $ids, true);
            if ($from === false) {
                return;
            }
            array_splice($ids, $from, 1);
            array_splice($ids, max(0, min($to, count($ids))), 0, [$itemId]);
            foreach ($ids as $pos => $id) {
                SetlistSong::where('id', $id)->update(['position' => $pos]);
            }
        });
        $this->changed($setlist);
    }

    public function setKey(SetlistSong $item, string $key): void
    {
        $item->update(['key_override' => $key === $item->song->key ? null : $key]);
        $this->changed($item->setlist);
    }

    /** Pick who leads a song: the setlist plays it in their key, and their key is marked used. */
    public function setLeader(SetlistSong $item, ?User $leader): void
    {
        if (! $leader) {
            $item->update(['leader_user_id' => null, 'key_override' => null]);
            $this->changed($item->setlist);

            return;
        }

        $lk = LeaderKey::where('song_id', $item->song_id)->where('user_id', $leader->id)->firstOrFail();
        $item->update(['leader_user_id' => $leader->id, 'key_override' => $lk->key === $item->song->key ? null : $lk->key]);
        $lk->update(['last_used_at' => now()]);
        $this->changed($item->setlist);
    }

    /**
     * The setlist's songs as the resolver wants them: title, effective key, and sections whose chords
     * are written in that key (no capo; the capo is a display choice).
     *
     * @return list<array{id:int, song_id:int, slug:string, title:string, artist:string, key:string, original:string, leader:?string, sections:list<array{0:string,1:list<string>}>}>
     */
    public function songs(Setlist $setlist): array
    {
        return $setlist->items()->with(['song.sections.lines', 'leader'])->get()->map(function (SetlistSong $it) {
            $key = $it->key();
            $steps = Chords::steps($it->song->key, $key);
            $flats = Chords::prefersFlats($key);

            return [
                'id' => $it->id, 'song_id' => $it->song_id, 'slug' => $it->song->slug,
                'title' => $it->song->title, 'artist' => $it->song->artist,
                'key' => $key, 'original' => $it->song->key, 'leader' => $it->leader?->name,
                'sections' => array_map(
                    fn ($s) => [$s['label'], array_map(fn ($l) => Chords::transposeLine($l, $steps, $flats), $s['lines'])],
                    $this->book->chart($it->song),
                ),
            ];
        })->all();
    }

    /**
     * Save the way out of $from into $next. $draft: from (null = last chord), into, style, custom.
     *
     * @return bool false when "Your own" has no chords
     */
    public function saveTransition(SetlistSong $from, array $nextSong, array $draft): bool
    {
        if ($draft['style'] === 'custom' && TransitionResolver::parseCustom($draft['custom'] ?? '') === []) {
            return false;
        }

        SetlistTransition::updateOrCreate(['setlist_song_id' => $from->id], [
            'from_chord' => $draft['from'],
            'into_section' => $draft['into'],
            'style' => $draft['style'],
            'custom_chords' => $draft['style'] === 'custom' ? $draft['custom'] : null,
            'written_for_song_id' => $nextSong['song_id'],
            'written_for_key' => $nextSong['key'],
        ]);
        $this->changed($from->setlist);

        return true;
    }

    public function removeTransition(SetlistSong $from): void
    {
        $from->transition()->delete();
        $this->changed($from->setlist);
    }

    /** The saved recipe in the shape the resolver reads, or null. */
    public function recipe(SetlistSong $from): ?array
    {
        $t = $from->transition()->with('writtenFor')->first();

        return $t ? [
            'from' => $t->from_chord, 'into' => $t->into_section, 'style' => $t->style, 'custom' => $t->custom_chords ?? '',
            'forTitle' => $t->writtenFor?->title, 'forKey' => $t->written_for_key,
        ] : null;
    }

    private function renumber(Setlist $setlist): void
    {
        foreach ($setlist->items()->pluck('id') as $pos => $id) {
            SetlistSong::where('id', $id)->update(['position' => $pos]);
        }
    }
}
