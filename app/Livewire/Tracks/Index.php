<?php

namespace App\Livewire\Tracks;

use App\Enums\RequestStatus;
use App\Enums\Stem;
use App\Models\Song;
use App\Models\SongRequest;
use App\Services\SongRequests;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * 05 Tracks and 06 New split: the queue for the church PC, on the database. Anyone may ask for a song;
 * Leaders and Admins retry and re-upload anyone's request; Admins run the splitter.
 */
#[Layout('components.layouts.app', ['title' => 'Tracks', 'tabs' => true, 'active' => 'tracks'])]
class Index extends Component
{
    use WithFileUploads;

    /** Open the New split sheet on load (the /tracks/new route). */
    public bool $new = false;

    public string $title = '';

    public string $artist = '';

    /** upload | link */
    public string $source = 'upload';

    public string $link = '';

    public $audio = null;

    /** The failed request a new file is being chosen for. */
    public $replacement = null;

    public ?int $replacing = null;

    /** The request this computer is splitting right now (the page draws that card itself, with the three stages). */
    public ?int $localId = null;

    public function mount(bool $new = false): void
    {
        $this->new = $new;
        $this->title = mb_substr((string) request()->query('title', ''), 0, 120);   // from a song's "Request practice tracks"
    }

    public function setSource(string $source): void
    {
        $this->source = in_array($source, ['upload', 'link'], true) ? $source : 'upload';
        $this->resetErrorBag();
    }

    public function addToQueue(SongRequests $requests): void
    {
        $this->validate([
            'title' => ['required', 'string', 'max:120'],
            'artist' => ['nullable', 'string', 'max:120'],
            'link' => [$this->source === 'link' ? 'required' : 'nullable', 'url'],
            'audio' => [$this->source === 'upload' ? 'required' : 'nullable', 'file', 'mimes:mp3,wav,m4a,aac,flac,ogg,mp4', 'max:204800'],
        ], [
            'title.required' => 'Type the song title.',
            'link.required' => 'Paste a YouTube link, or choose Upload file.',
            'link.url' => 'That doesn\'t look like a link.',
            'audio.required' => 'Choose an audio file, or paste a link.',
            'audio.mimes' => 'That file isn\'t audio. Use MP3, WAV or M4A.',
        ]);

        [$req, $isNew] = $requests->request(auth()->user(), $this->title, $this->artist, $this->source, $this->link, $this->source === 'upload' ? $this->audio : null);
        if (! $isNew) {
            $this->addError('title', "“{$req->song->title}” is already in ".$this->where($req).'.');

            return;
        }
        if (Gate::allows('split-songs')) {
            $this->afterAdd('Added. Splitting on this computer.');
            $this->dispatch('split-now', id: $req->id);   // the page's splitter takes it straight away

            return;
        }
        $this->afterAdd('Added to the queue. The church PC will pick it up.');
    }

    public function retry(int $id, SongRequests $requests): void
    {
        $requests->retry(SongRequest::findOrFail($id), auth()->user());
    }

    /** Remove a request and its tracks (its song too, when the song only held the tracks). */
    public function remove(int $id, SongRequests $requests): void
    {
        $req = SongRequest::with('song')->findOrFail($id);
        try {
            $requests->delete($req, auth()->user());
        } catch (\DomainException $e) {
            $this->dispatch('toast', message: $e->getMessage());

            return;
        }
        $this->dispatch('toast', message: "Deleted {$req->song->title}");
    }

    public function chooseFor(int $id): void
    {
        $this->replacing = $id;
    }

    public function replaceAudio(SongRequests $requests): void
    {
        $this->validate(['replacement' => ['required', 'file', 'mimes:mp3,wav,m4a,aac,flac,ogg,mp4', 'max:204800']], ['replacement.mimes' => 'That file isn\'t audio.']);
        $requests->replaceAudio(SongRequest::findOrFail($this->replacing), auth()->user(), $this->replacement);
        $this->reset('replacement', 'replacing');
        $this->dispatch('toast', message: 'File sent. Back in line.');
    }

    private function afterAdd(string $message): void
    {
        $this->reset('title', 'artist', 'link', 'audio');
        $this->source = 'upload';
        $this->dispatch('close-sheet');
        $this->dispatch('toast', message: $message);
    }

    private function where(SongRequest $r): string
    {
        return match ($r->status) {
            RequestStatus::Splitting => 'Splitting now',
            RequestStatus::Pending => 'In line',
            RequestStatus::Failed => 'Needs attention',
            RequestStatus::Ready => 'Ready',
        };
    }

    public function render(SongRequests $requests)
    {
        $requests->releaseStale();
        $all = SongRequest::with(['song', 'claimer'])->orderBy('id')->get();
        $line = $all->where('status', RequestStatus::Pending)->values();

        return view('livewire.tracks.index', [
            'splitting' => $all->where('status', RequestStatus::Splitting)->reject(fn ($r) => $r->id === $this->localId)->values(),
            'failed' => $all->where('status', RequestStatus::Failed)->values(),
            'waiting' => $line,
            'ready' => $all->where('status', RequestStatus::Ready)->values()->map(fn ($r) => [
                'request' => $r, 'size' => $requests->total($r->song), 'count' => $r->song->tracks()->count(),
            ]),
            'stems' => Stem::cases(),
            'canSplit' => Gate::allows('split-songs'),
            'canManage' => Gate::allows('manage-tracks'),
        ]);
    }
}
