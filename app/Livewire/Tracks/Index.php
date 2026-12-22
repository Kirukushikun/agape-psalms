<?php

namespace App\Livewire\Tracks;

use App\Support\SampleData;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * 05 Tracks and 06 New split. The queue is the church PC's split queue: Splitting, Failed,
 * Waiting, Ready. Scaffold: the queue lives in the component, so a reload starts over, and
 * nothing is split.
 */
#[Layout('components.layouts.app', ['title' => 'Tracks', 'tabs' => true, 'active' => 'tracks'])]
class Index extends Component
{
    /** Open the New split sheet on load (the /tracks/new route). */
    public bool $new = false;

    public string $title = '';

    public string $artist = '';

    /** upload | link */
    public string $source = 'upload';

    public string $link = '';

    /** @var list<array{title:string, note:string}> */
    public array $waiting = [
        ['title' => 'It Is Well', 'note' => 'Next'],
        ['title' => 'Holy, Holy, Holy', 'note' => 'Second in line'],
    ];

    /** @var list<array{title:string, note:string, reason:string}> */
    public array $failed = [
        ['title' => 'Blessed Assurance', 'note' => 'Requested yesterday', 'reason' => 'YouTube blocked the download. Uploading the audio file works every time.'],
    ];

    /** @var list<array{title:string, note:string}> */
    public array $ready = [
        ['title' => 'Amazing Grace', 'note' => '6 stems · 17 MB'],
        ['title' => 'Way Maker', 'note' => '6 stems · 21 MB'],
    ];

    public function mount(bool $new = false): void
    {
        $this->new = $new;
    }

    public function setSource(string $source): void
    {
        $this->source = $source === 'link' ? 'link' : 'upload';
        $this->resetErrorBag();
    }

    /** A song already requested or split is shown instead of being added again. */
    private function existing(string $title): ?string
    {
        $needle = Str::lower(trim($title));
        $lists = ['Splitting now' => [['title' => 'Be Thou My Vision']], 'In line' => $this->waiting, 'Needs attention' => $this->failed, 'Ready' => $this->ready];
        foreach ($lists as $where => $rows) {
            foreach ($rows as $row) {
                if (Str::lower($row['title']) === $needle) {
                    return $where;
                }
            }
        }

        return null;
    }

    public function addToQueue(): void
    {
        $this->validate([
            'title' => ['required', 'string', 'max:120'],
            'artist' => ['nullable', 'string', 'max:120'],
            'link' => [$this->source === 'link' ? 'required' : 'nullable', 'url'],
        ], [
            'title.required' => 'Type the song title.',
            'link.required' => 'Paste a YouTube link, or choose Upload file.',
            'link.url' => 'That doesn\'t look like a link.',
        ]);

        if ($where = $this->existing($this->title)) {
            $this->addError('title', "“{$this->title}” is already in {$where}.");

            return;
        }

        $this->waiting[] = ['title' => trim($this->title), 'note' => count($this->waiting) ? 'Waiting' : 'Next'];
        $this->reset('title', 'artist', 'link', 'source');
        $this->dispatch('close-sheet');
        $this->dispatch('toast', message: 'Added to the queue. Nothing is saved yet (scaffold).');
    }

    public function retry(int $index): void
    {
        if (! isset($this->failed[$index])) {
            return;
        }
        $row = $this->failed[$index];
        array_splice($this->failed, $index, 1);
        $this->waiting[] = ['title' => $row['title'], 'note' => 'Waiting'];
    }

    public function render()
    {
        return view('livewire.tracks.index', ['stems' => SampleData::stems()]);
    }
}
