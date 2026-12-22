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
 * Editors and Admins retry, re-upload and attach stems made elsewhere.
 */
#[Layout('components.layouts.app', ['title' => 'Tracks', 'tabs' => true, 'active' => 'tracks'])]
class Index extends Component
{
    use WithFileUploads;

    /** Open the New split sheet on load (the /tracks/new route). */
    public bool $new = false;

    public string $title = '';

    public string $artist = '';

    /** upload | link | stems */
    public string $source = 'upload';

    public string $link = '';

    public $audio = null;

    /** @var array<string, mixed> one optional file per stem, keyed by stem name */
    public array $stemFiles = [];

    /** The failed request a new file is being chosen for. */
    public $replacement = null;

    public ?int $replacing = null;

    public function mount(bool $new = false): void
    {
        $this->new = $new;
        $this->title = mb_substr((string) request()->query('title', ''), 0, 120);   // from a song's "Request practice tracks"
    }

    public function setSource(string $source): void
    {
        $this->source = in_array($source, ['upload', 'link', 'stems'], true) ? $source : 'upload';
        $this->resetErrorBag();
    }

    public function addToQueue(SongRequests $requests): void
    {
        $stems = $this->source === 'stems';
        if ($stems) {
            abort_unless(Gate::allows('split-songs'), 403);
        }

        $this->validate([
            'title' => ['required', 'string', 'max:120'],
            'artist' => ['nullable', 'string', 'max:120'],
            'link' => [$this->source === 'link' ? 'required' : 'nullable', 'url'],
            'audio' => [$this->source === 'upload' ? 'required' : 'nullable', 'file', 'mimes:mp3,wav,m4a,aac,flac,ogg,mp4', 'max:204800'],
            'stemFiles.*' => ['nullable', 'file', 'mimes:mp3,wav,m4a,aac,flac,ogg', 'max:204800'],
        ], [
            'title.required' => 'Type the song title.',
            'link.required' => 'Paste a YouTube link, or choose Upload file.',
            'link.url' => 'That doesn\'t look like a link.',
            'audio.required' => 'Choose an audio file, or paste a link.',
            'audio.mimes' => 'That file isn\'t audio. Use MP3, WAV or M4A.',
        ]);

        if ($stems) {
            $files = array_filter($this->stemFiles);
            if (! $files) {
                $this->addError('stemFiles', 'Choose at least one stem file.');

                return;
            }
            [$req] = $requests->request(auth()->user(), $this->title, $this->artist, 'stems');
            if ($req->status === RequestStatus::Splitting) {
                $this->addError('title', 'That song is being split right now.');

                return;
            }
            $n = $requests->attachStems(auth()->user(), $req->song, $files);
            $this->afterAdd("Added $n stem".($n === 1 ? '' : 's').'.');

            return;
        }

        [$req, $isNew] = $requests->request(auth()->user(), $this->title, $this->artist, $this->source, $this->link, $this->source === 'upload' ? $this->audio : null);
        if (! $isNew) {
            $this->addError('title', "“{$req->song->title}” is already in ".$this->where($req).'.');

            return;
        }
        $this->afterAdd('Added to the queue. The church PC will pick it up.');
    }

    public function retry(int $id, SongRequests $requests): void
    {
        $requests->retry(SongRequest::findOrFail($id), auth()->user());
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
        $this->reset('title', 'artist', 'link', 'audio', 'stemFiles');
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
            'splitting' => $all->where('status', RequestStatus::Splitting)->values(),
            'failed' => $all->where('status', RequestStatus::Failed)->values(),
            'waiting' => $line,
            'ready' => $all->where('status', RequestStatus::Ready)->values()->map(fn ($r) => [
                'request' => $r, 'size' => $requests->total($r->song), 'count' => $r->song->tracks()->count(),
            ]),
            'stems' => Stem::cases(),
            'canSplit' => Gate::allows('split-songs'),
        ]);
    }
}
