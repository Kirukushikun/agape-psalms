<?php

namespace App\Services;

use App\Enums\SectionType;
use App\Events\LiveEnded;
use App\Events\LiveOperatorChanged;
use App\Events\LiveSectionChanged;
use App\Events\LiveSongChanged;
use App\Events\LiveStarted;
use App\Models\Activity;
use App\Models\LiveSession;
use App\Models\Setlist;
use App\Models\Song;
use App\Models\User;
use App\Models\UserSongSetting;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/**
 * Live mode: one operator moves the whole team through a song, section by section.
 *
 * Idle -> Live (an operator starts) -> Live (section or song changes, operator handed over) -> Ended.
 * Only one session is live at a time. Every change is checked here against the session's CURRENT
 * operator (not whoever was operator when the page opened), then broadcast. Phones sync by section,
 * never by scroll position, because screens differ in size, text size, key and capo.
 */
class Live
{
    public function __construct(private SongBook $book, private Setlists $setlists) {}

    public function active(): ?LiveSession
    {
        return LiveSession::active();
    }

    /**
     * Go live on a song. If a session is already live: its operator may switch it to this song,
     * anyone else just gets the live session back. Returns [session, started].
     *
     * @return array{0: LiveSession, 1: bool}
     */
    public function start(User $by, Song $song, ?Setlist $setlist = null): array
    {
        LiveSession::endForgotten();

        return DB::transaction(function () use ($by, $song, $setlist) {
            $live = LiveSession::live()->lockForUpdate()->latest('id')->first();

            if ($live) {
                if ($live->operator_user_id === $by->id && ($live->song_id !== $song->id || $live->setlist_id !== $setlist?->id)) {
                    $live->update(['song_id' => $song->id, 'setlist_id' => $setlist?->id, 'current_section' => 0]);
                    $this->send(new LiveSongChanged($live));
                }

                return [$live, false];
            }

            $live = LiveSession::create([
                'song_id' => $song->id, 'setlist_id' => $setlist?->id, 'operator_user_id' => $by->id,
                'current_section' => 0, 'started_at' => now(),
            ]);
            Activity::record('live.started', $live, ['song' => $song->title], $by->id);
            $this->send(new LiveStarted($live));

            return [$live, true];
        });
    }

    public function end(LiveSession $session, User $by): void
    {
        $session->refresh();
        if (! $session->isLive()) {
            return;
        }
        // the operator ends it; an Admin can too, for when the operator's phone has gone
        if ($session->operator_user_id !== $by->id && ! $by->role->canManagePeople()) {
            throw new AuthorizationException('Only the operator can end live mode.');
        }

        $session->update(['ended_at' => now()]);
        Activity::record('live.ended', $session, userId: $by->id);
        $this->send(new LiveEnded($session));
    }

    /** Move everyone to a place in the sung order. Returns the place actually used. */
    public function section(LiveSession $session, User $by, int $index): int
    {
        $session = $this->operated($session, $by);
        $last = max(0, count($this->order($session->song)) - 1);
        $index = max(0, min($last, $index));

        if ($index !== $session->current_section) {
            $session->update(['current_section' => $index]);
            $this->send(new LiveSectionChanged($session));
        }

        return $index;
    }

    /** Move to another song of the setlist (0-based position); everyone moves with the operator. */
    public function song(LiveSession $session, User $by, int $position): bool
    {
        $session = $this->operated($session, $by);
        $item = $session->setlist?->items()->where('position', $position)->first();
        if (! $item || $item->song_id === $session->song_id) {
            return false;
        }

        $session->update(['song_id' => $item->song_id, 'current_section' => 0]);
        $this->send(new LiveSongChanged($session));

        return true;
    }

    /** Pass the operator role to someone else on the team. */
    public function handOver(LiveSession $session, User $by, User $to): void
    {
        $session = $this->operated($session, $by);
        if (! $to->active || $to->id === $by->id) {
            return;
        }

        $session->update(['operator_user_id' => $to->id]);
        Activity::record('live.handover', $session, ['to' => $to->name], $by->id);
        $this->send(new LiveOperatorChanged($session));
    }

    /** The session, only if it is still live and $by is its operator right now. */
    private function operated(LiveSession $session, User $by): LiveSession
    {
        $session->refresh();
        if (! $session->isLive() || $session->operator_user_id !== $by->id) {
            throw new AuthorizationException('Only the operator can do that.');
        }

        return $session;
    }

    // ---- what is on the screen ------------------------------------------------------------

    /**
     * The song's sung order as places in the chart. Falls back to the chart's own order if there is
     * no arrangement, or none of it points at a section that still exists.
     *
     * @return list<int>
     */
    public function order(Song $song): array
    {
        $count = $song->sections()->count();
        $own = array_values(array_filter((array) $song->arrangement, fn ($i) => is_int($i) && $i >= 0 && $i < $count));

        return $own !== [] ? $own : range(0, max(0, $count - 1));
    }

    /**
     * Everything a live screen shows. $band: the band's key with no capo (following); otherwise the
     * viewer's own key and capo.
     *
     * @return array{title:string, artist:string, setlist:?string, position:?int, total:?int, key:string, capo:int, sections:list<array{code:string, name:string, lines:array}>}
     */
    public function view(LiveSession $session, ?User $viewer, bool $band): array
    {
        $song = $session->song;
        $chart = $this->book->chart($song);
        $item = $session->setlist?->items()->where('song_id', $song->id)->first();
        $bandKey = $item?->key() ?? $song->key;

        $key = $bandKey;
        $capo = 0;
        if (! $band && $viewer) {
            $mine = UserSongSetting::where('user_id', $viewer->id)->where('song_id', $song->id)->first();
            $key = $mine?->key ?: $bandKey;
            $capo = UserSongSetting::capoFor($viewer, $mine);
        } elseif ($viewer && $viewer->id === $session->operator_user_id) {
            $capo = UserSongSetting::capoFor($viewer, UserSongSetting::where('user_id', $viewer->id)->where('song_id', $song->id)->first());
        }

        $steps = Chords::steps($song->key, $key) - $capo;
        $flats = Chords::prefersFlats(Chords::shiftKey($key, -$capo));

        $sections = array_map(function ($i) use ($chart, $steps, $flats) {
            $s = $chart[$i];

            return [
                'code' => $this->code($s['type'], $s['label']), 'name' => $s['label'],
                'lines' => array_map(fn ($l) => Chords::parse(Chords::transposeLine($l, $steps, $flats)), $s['lines']),
            ];
        }, $this->order($song));

        return [
            'title' => $song->title, 'artist' => $song->artist, 'slug' => $song->slug,
            'setlist' => $session->setlist?->name,
            'position' => $item ? $item->position : null,
            'total' => $session->setlist?->items()->count(),
            'key' => $key, 'capo' => $capo, 'sections' => $sections,
        ];
    }

    /** The short name on a section button: V1, PC, C, B. */
    public function code(SectionType $type, string $label): string
    {
        return match ($type) {
            SectionType::Verse => 'V'.preg_replace('/\D/', '', $label),
            SectionType::Chorus => 'C',
            SectionType::Pre => 'PC',
            SectionType::Bridge => 'B',
            SectionType::Intro => 'In',
            SectionType::Outro => 'Out',
            SectionType::Solo => 'So',
            SectionType::Tag => 'T',
        };
    }

    /** What a phone asks for to catch up after sleeping or losing signal. */
    public function state(?LiveSession $session): array
    {
        return $session ? [
            'live' => $session->isLive(), 'session' => $session->id, 'index' => $session->current_section,
            'song' => $session->song_id, 'operator' => $session->operator_user_id,
        ] : ['live' => false];
    }

    /**
     * Tell the phones. If the realtime server is down the change still stands (it is in the database), and
     * phones pick it up from /live/state when they reconnect; the operator's tap must never fail because of it.
     */
    private function send(object $event): void
    {
        try {
            event($event);
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
