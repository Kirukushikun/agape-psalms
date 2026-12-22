<?php

namespace App\Livewire\Songs;

use App\Services\ChordPro;
use App\Services\Chords;
use App\Services\SongBook;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * Add a song: type a title and open the editor, or paste a chart (ChordPro, or chords over lyrics
 * copied from anywhere) or load a .pro / .txt file. Reading the file happens in the browser.
 */
#[Layout('components.layouts.app', ['title' => 'Add a song', 'tabs' => false])]
class Create extends Component
{
    public string $title = '';

    public string $artist = '';

    public string $key = '';

    public string $text = '';

    public function mount(): void
    {
        Gate::authorize('edit-songs');
    }

    public function save(SongBook $book)
    {
        Gate::authorize('edit-songs');

        $this->validate([
            'title' => ['nullable', 'string', 'max:120'],
            'artist' => ['nullable', 'string', 'max:120'],
            'key' => ['nullable', 'in:'.implode(',', array_unique([...Chords::SHARP, ...Chords::FLAT]))],
            'text' => ['nullable', 'string', 'max:60000'],
        ], ['key.in' => 'Pick a key from the list.', 'text.max' => 'That is too long to be one song.']);

        $parsed = ChordPro::parse($this->text);
        $title = trim($this->title) !== '' ? trim($this->title) : ($parsed['meta']['title'] ?? '');
        if ($title === '') {
            $this->addError('title', 'Give the song a title.');

            return;
        }

        $meta = array_filter([
            'title' => $title,
            'artist' => trim($this->artist) !== '' ? trim($this->artist) : ($parsed['meta']['artist'] ?? ''),
            'key' => $this->key ?: ($parsed['meta']['key'] ?? null),
            'tempo' => $parsed['meta']['tempo'] ?? null,
            'time' => $parsed['meta']['time'] ?? null,
        ], fn ($v) => $v !== null);

        $song = $book->create($meta, $parsed['sections'], auth()->user());

        // A song typed from scratch has nothing yet: go straight to the editor.
        return $this->redirectRoute($parsed['sections'] ? 'songs.show' : 'songs.edit', $song->slug);
    }

    public function render()
    {
        return view('livewire.songs.create', ['keys' => Chords::SHARP]);
    }
}
