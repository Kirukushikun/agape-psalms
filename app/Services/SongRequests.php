<?php

namespace App\Services;

use App\Enums\RequestStatus;
use App\Enums\Stem;
use App\Models\Activity;
use App\Models\Song;
use App\Models\SongRequest;
use App\Models\Track;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * The tracks queue. Splitting happens in the browser of a capable PC; the server stores the audio and the
 * stems and keeps the queue honest.
 *
 *   Pending -> Splitting (a PC claims it) -> Ready
 *   Splitting -> Failed (reason) -> Pending (retry)
 *   Splitting -> Pending (the PC releases it, or goes quiet for CLAIM_MINUTES)
 *
 * A song is requested once: asking again shows the existing request instead of adding another.
 */
class SongRequests
{
    /** A claim with no heartbeat for this long (the page sends one every 15 s) goes back to the queue. */
    public const CLAIM_MINUTES = 5;

    public const DISK = 'local';

    public function __construct(private SongBook $book) {}

    /**
     * Ask for a song's tracks. A song the Library does not have is made unlisted: it only holds the tracks
     * (no chart, no lyrics, not in the Library, setlists or live). Writing it in the Library later adopts it.
     *
     * @return array{0: SongRequest, 1: bool} the request, and whether it is new
     */
    public function request(User $by, string $title, string $artist, string $source, ?string $link = null, ?UploadedFile $audio = null): array
    {
        return DB::transaction(function () use ($by, $title, $artist, $source, $link, $audio) {
            $song = Song::whereRaw('lower(title) = ?', [mb_strtolower(trim($title))])->first()
                ?? $this->book->createUnlisted(trim($title), trim($artist), $by);

            if ($existing = $song->request) {
                return [$existing, false];
            }

            $req = SongRequest::create([
                'song_id' => $song->id, 'requested_by' => $by->id, 'source' => $source,
                'link' => $source === 'link' ? $link : null,
            ]);
            if ($audio) {
                $req->update(['source_path' => $audio->storeAs('sources', $req->id.'.'.$this->ext($audio), self::DISK)]);
            }
            Activity::record('request.created', $req, ['song' => $song->title], $by->id);

            return [$req, true];
        });
    }

    /** Hand over the audio for a request that failed or was waiting for a file, and put it back in line. */
    public function replaceAudio(SongRequest $req, User $by, UploadedFile $audio): void
    {
        $this->canManage($req, $by);
        if ($req->source_path) {
            Storage::disk(self::DISK)->delete($req->source_path);
        }
        $req->update([
            'source' => 'upload', 'link' => null, 'status' => RequestStatus::Pending, 'failed_reason' => null,
            'source_path' => $audio->storeAs('sources', $req->id.'.'.$this->ext($audio), self::DISK),
            'claimed_by' => null, 'claimed_at' => null, 'progress' => 0,
        ]);
    }

    public function retry(SongRequest $req, User $by): void
    {
        $this->canManage($req, $by);
        if ($req->status !== RequestStatus::Failed) {
            return;
        }
        $req->update(['status' => RequestStatus::Pending, 'failed_reason' => null, 'claimed_by' => null, 'claimed_at' => null, 'progress' => 0]);
    }

    /**
     * Delete a request and the tracks it made. Not while a PC is splitting it (Stop it first). A song that only
     * held the tracks goes with them; a Library song stays, without its tracks.
     */
    public function delete(SongRequest $req, User $by): void
    {
        $this->canManage($req, $by);
        $req->refresh();
        if ($req->status === RequestStatus::Splitting) {
            throw new \DomainException('This song is being split right now. Stop it first.');
        }

        DB::transaction(function () use ($req, $by) {
            $song = $req->song;
            Activity::record('request.deleted', $req, ['song' => $song->title], $by->id);
            $this->purgeFiles($song);
            $song->tracks()->delete();
            $req->delete();
            if (! $song->listed) {
                $song->delete();
            }
        });
    }

    /** Remove a song's stem files and the source audio from the disk. */
    public function purgeFiles(Song $song): void
    {
        $disk = Storage::disk(self::DISK);
        $disk->deleteDirectory("tracks/{$song->id}");
        if ($song->request?->source_path) {
            $disk->delete($song->request->source_path);
        }
    }

    // ---- the splitting PC --------------------------------------------------------------------

    /** Take the next waiting request (or the one asked for, if it is still waiting). Gives back stale claims first. */
    public function claim(User $by, ?int $id = null): ?SongRequest
    {
        $this->releaseStale();

        return DB::transaction(function () use ($by, $id) {
            $req = SongRequest::where('status', RequestStatus::Pending)->when($id, fn ($q) => $q->where('id', $id))->orderBy('id')->lockForUpdate()->first();
            if (! $req) {
                return null;
            }
            $req->update(['status' => RequestStatus::Splitting, 'claimed_by' => $by->id, 'claimed_at' => now(), 'progress' => 0]);

            return $req->load('song');
        });
    }

    /** The splitting PC says it is still working. */
    public function heartbeat(SongRequest $req, User $by, int $progress): void
    {
        $this->claimedBy($req, $by);
        $req->update(['claimed_at' => now(), 'progress' => max(0, min(99, $progress))]);
    }

    /** Keep one stem the PC made. */
    public function storeStem(SongRequest $req, User $by, Stem $stem, $stream, ?string $mime = null): Track
    {
        $this->claimedBy($req, $by);
        $req->update(['claimed_at' => now()]);

        return $this->putStem($req->song, $stem, $stream, $mime);
    }

    /**
     * Keep one stem that arrives in pieces (a web server often refuses a body over 1 MB). Pieces come in order:
     * each says where it starts ($at) and how big the whole stem is ($total). The last one completes the stem.
     * Returns the Track once the stem is whole, null while more is expected.
     */
    public function storeStemPiece(SongRequest $req, User $by, Stem $stem, string $piece, int $at, int $total, ?string $mime = null): ?Track
    {
        $this->claimedBy($req, $by);
        $req->update(['claimed_at' => now()]);

        if ($total < 1 || $piece === '' || $at < 0 || $at + strlen($piece) > $total) {
            throw new \DomainException('That piece of the track does not fit.');
        }

        $disk = Storage::disk(self::DISK);
        $part = "tracks/{$req->song_id}/{$stem->value}.part";
        $have = $at === 0 ? 0 : ($disk->exists($part) ? $disk->size($part) : -1);
        if ($have !== $at) {
            throw new \DomainException('That piece is out of order. Send the track again from the start.');
        }

        $disk->put($part, ($at === 0 ? '' : $disk->get($part)).$piece);
        if ($at + strlen($piece) < $total) {
            return null;
        }

        $final = "tracks/{$req->song_id}/{$stem->value}";
        $disk->delete($final);
        $disk->move($part, $final);

        return Track::updateOrCreate(['song_id' => $req->song_id, 'stem' => $stem], [
            'path' => $final, 'size' => $disk->size($final), 'mime' => $mime ?: 'audio/mpeg',
        ]);
    }

    public function complete(SongRequest $req, User $by): void
    {
        $this->claimedBy($req, $by);
        $have = $req->song->tracks()->count();
        if ($have < count(Stem::cases())) {
            throw new \DomainException('Only '.$have.' of '.count(Stem::cases()).' stems have arrived.');
        }

        $req->update(['status' => RequestStatus::Ready, 'progress' => 100, 'claimed_at' => now(), 'failed_reason' => null]);
        if ($req->source_path) {   // the source audio is no longer needed once the stems exist
            Storage::disk(self::DISK)->delete($req->source_path);
            $req->update(['source_path' => null]);
        }
        Activity::record('request.ready', $req, userId: $by->id);
    }

    public function fail(SongRequest $req, User $by, string $reason): void
    {
        $this->claimedBy($req, $by);
        $req->update(['status' => RequestStatus::Failed, 'failed_reason' => mb_substr($reason, 0, 240), 'claimed_by' => null, 'claimed_at' => null]);
    }

    /** The PC gives the request back without failing it (the page was closed, say). */
    public function release(SongRequest $req, User $by): void
    {
        $this->claimedBy($req, $by);
        $req->update(['status' => RequestStatus::Pending, 'claimed_by' => null, 'claimed_at' => null, 'progress' => 0]);
    }

    public function releaseStale(): int
    {
        return SongRequest::where('status', RequestStatus::Splitting)
            ->where('claimed_at', '<', now()->subMinutes(self::CLAIM_MINUTES))
            ->update(['status' => RequestStatus::Pending, 'claimed_by' => null, 'claimed_at' => null, 'progress' => 0]);
    }

    // ---- stems the team already has (from Moises, say) -----------------------------------------

    /**
     * Attach stems that were made elsewhere. The request, if the song has one, becomes Ready only when
     * all six are there; one song, one request.
     *
     * @param  array<string, UploadedFile>  $files  keyed by stem name
     */
    public function attachStems(User $by, Song $song, array $files): int
    {
        $n = 0;
        foreach (Stem::cases() as $stem) {
            if (isset($files[$stem->value])) {
                $f = $files[$stem->value];
                $this->putStem($song, $stem, fopen($f->getRealPath(), 'r'), $f->getMimeType());
                $n++;
            }
        }

        if ($song->tracks()->count() === count(Stem::cases())) {
            $req = $song->request ?? SongRequest::create(['song_id' => $song->id, 'requested_by' => $by->id, 'source' => 'stems']);
            $req->update(['status' => RequestStatus::Ready, 'progress' => 100, 'claimed_by' => null, 'claimed_at' => null, 'failed_reason' => null]);
        }
        Activity::record('tracks.attached', $song, ['count' => $n], $by->id);

        return $n;
    }

    // ---- reading ------------------------------------------------------------------------------

    public function total(Song $song): int
    {
        return (int) $song->tracks()->sum('size');
    }

    private function putStem(Song $song, Stem $stem, $stream, ?string $mime): Track
    {
        $path = "tracks/{$song->id}/{$stem->value}";
        Storage::disk(self::DISK)->put($path, $stream);
        if (is_resource($stream)) {
            fclose($stream);
        }

        return Track::updateOrCreate(['song_id' => $song->id, 'stem' => $stem], [
            'path' => $path, 'size' => Storage::disk(self::DISK)->size($path), 'mime' => $mime ?: 'audio/mpeg',
        ]);
    }

    private function claimedBy(SongRequest $req, User $by): void
    {
        $req->refresh();
        if ($req->status !== RequestStatus::Splitting || $req->claimed_by !== $by->id) {
            throw new AuthorizationException('This request is not being split by you.');
        }
    }

    private function canManage(SongRequest $req, User $by): void
    {
        if ($req->requested_by !== $by->id && ! $by->role->canManageTracks()) {
            throw new AuthorizationException('Only who asked, or a leader, can do that.');
        }
    }

    private function ext(UploadedFile $f): string
    {
        return strtolower($f->getClientOriginalExtension() ?: 'audio');
    }
}
