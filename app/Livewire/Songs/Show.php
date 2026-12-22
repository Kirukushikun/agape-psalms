<?php

namespace App\Livewire\Songs;

use App\Services\Chords;
use App\Support\SampleData;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * 02 Song chart + 02b Leader keys. Scaffold: the sample chart is written in G; key, capo and
 * leader choices change what is shown but nothing is saved.
 */
#[Layout('components.layouts.app', ['title' => 'Song chart', 'tabs' => false])]
class Show extends Component
{
    public string $slug = '';

    /** The key it sounds in. */
    public string $key = 'G';

    public int $capo = 0;

    /** The leader whose key is shown, or '' for the original. */
    public string $who = '';

    public function mount(string $song): void
    {
        $data = SampleData::song($song);
        abort_if($data === null, 404);

        $this->slug = $song;
        $this->key = $data['key'];
    }

    public function keyUp(): void
    {
        $this->setKey(Chords::shiftKey($this->key, 1));
    }

    public function keyDown(): void
    {
        $this->setKey(Chords::shiftKey($this->key, -1));
    }

    public function capoUp(): void
    {
        $this->capo = min(7, $this->capo + 1);
    }

    public function capoDown(): void
    {
        $this->capo = max(0, $this->capo - 1);
    }

    /** Choose a leader's key, or '' for the original. */
    public function useLeader(string $who): void
    {
        if ($who === '') {
            $this->key = SampleData::song($this->slug)['key'];
            $this->who = '';

            return;
        }

        $leader = collect(SampleData::leaders())->firstWhere(0, $who);
        abort_if($leader === null, 404);

        $this->key = $leader[1];
        $this->who = $who;
    }

    private function setKey(string $key): void
    {
        $this->key = $key;
        $this->who = '';
    }

    /** The chart as ChordPro lines, with chords moved to the chosen key and capo. */
    public function sections(): array
    {
        $chart = SampleData::chartFor($this->slug);
        $steps = Chords::steps($chart['written'], $this->key) - $this->capo;
        $flats = Chords::prefersFlats(Chords::shiftKey($this->key, -$this->capo));

        return array_map(fn ($s) => [
            $s[0],
            array_map(fn ($l) => Chords::parse(Chords::transposeLine($l, $steps, $flats)), $s[1]),
        ], $chart['sections']);
    }

    public function render()
    {
        $song = SampleData::song($this->slug);

        return view('livewire.songs.show', [
            'song' => $song,
            'sections' => $this->sections(),
            'leaders' => SampleData::leaders(),
            'shape' => Chords::shiftKey($this->key, -$this->capo),
        ]);
    }
}
