<?php

namespace App\Livewire\Setlists;

use App\Services\Chords;
use App\Services\TransitionResolver as Resolver;
use App\Support\SampleSetlist;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * 04b Setlist song. A song opened from a setlist looks like the normal chart; swipe moves between
 * songs. Under the last section sits a transition into the next song.
 *
 * Scaffold: transitions are kept in the session, keyed by the slot (the gap after the song at
 * that position), so reordering the setlist moves the songs but not the transitions, and each one
 * is worked out again from whichever song is now next.
 */
#[Layout('components.layouts.app', ['title' => 'Setlist song', 'tabs' => false])]
class Show extends Component
{
    public int $setlist = 1;

    /** 0-based position of the song on screen. */
    public int $i = 0;

    public int $count = 0;

    /** The transition being edited in the sheet, or null. */
    public ?array $draft = null;

    public function mount(int $setlist, int $position): void
    {
        $songs = SampleSetlist::withCharts($setlist);
        abort_if($songs === null || $position < 1 || $position > count($songs), 404);

        $this->setlist = $setlist;
        $this->count = count($songs);
        $this->i = $position - 1;
    }

    public function go(int $n): void
    {
        if ($n >= 0 && $n < $this->count) {
            $this->i = $n;
            $this->draft = null;
        }
    }

    private function songs(): array
    {
        return SampleSetlist::withCharts($this->setlist);
    }

    private function sessionKey(): string
    {
        return "scaffold.transitions.{$this->setlist}";
    }

    /** @return array<int, array> saved transitions by slot */
    private function saved(): array
    {
        return session($this->sessionKey(), []);
    }

    public function openTransition(): void
    {
        $songs = $this->songs();
        abort_if($this->i >= $this->count - 1, 404);

        $t = $this->saved()[$this->i] ?? null;
        $this->draft = [
            'from' => $t['from'] ?? null,
            'into' => $t['into'] ?? $songs[$this->i + 1]['sections'][0][0],
            'style' => $t['style'] ?? 'dom',
            'custom' => $t['custom'] ?? '',
            'forTitle' => $t['forTitle'] ?? null,
            'forKey' => $t['forKey'] ?? null,
            'pick' => false,
        ];
        $this->dispatch('open-sheet', name: 'trn');
    }

    public function togglePick(): void
    {
        $this->draft['pick'] = ! ($this->draft['pick'] ?? false);
    }

    public function pickFrom(string $chord): void
    {
        $a = $this->songs()[$this->i];
        // choosing the song's own last chord means "last chord" again, so it follows edits to the chart
        $this->draft['from'] = $chord === Resolver::lastChord($a) ? null : $chord;
        $this->draft['pick'] = false;
    }

    public function setInto(string $section): void
    {
        $names = array_column($this->songs()[$this->i + 1]['sections'], 0);
        if (in_array($section, $names, true)) {
            $this->draft['into'] = $section;
        }
    }

    public function setStyle(string $style): void
    {
        $valid = array_merge(array_column(Resolver::STYLES, 0), ['custom']);
        if (! in_array($style, $valid, true)) {
            return;
        }

        // moving to "Your own": start from what the last style suggested, so it can be edited
        if ($style === 'custom' && $this->draft['style'] !== 'custom' && trim($this->draft['custom']) === '') {
            $songs = $this->songs();
            $this->draft['custom'] = implode(' - ', Resolver::resolve($songs[$this->i], $songs[$this->i + 1], $this->draft)['chords']);
        }
        $this->draft['style'] = $style;
    }

    /** @return bool whether it was saved (false keeps the sheet open) */
    public function saveTransition(): bool
    {
        if ($this->draft === null) {
            return false;
        }
        $songs = $this->songs();
        $b = $songs[$this->i + 1];

        if ($this->draft['style'] === 'custom' && Resolver::parseCustom($this->draft['custom']) === []) {
            return false;
        }

        $resolved = Resolver::resolve($songs[$this->i], $b, $this->draft);
        $all = $this->saved();
        $all[$this->i] = [
            'from' => $this->draft['from'],
            'into' => $resolved['into'],
            'style' => $this->draft['style'],
            'custom' => $this->draft['custom'],
            'forTitle' => $b['title'],
            'forKey' => $b['key'],
        ];
        session([$this->sessionKey() => $all]);
        $this->draft = null;
        $this->dispatch('close-sheet');

        return true;
    }

    public function removeTransition(): void
    {
        $all = $this->saved();
        unset($all[$this->i]);
        session([$this->sessionKey() => $all]);
        $this->draft = null;
        $this->dispatch('close-sheet');
    }

    public function render()
    {
        $songs = $this->songs();
        $song = $songs[$this->i];
        $next = $songs[$this->i + 1] ?? null;
        $prev = $songs[$this->i - 1] ?? null;
        $saved = $next ? ($this->saved()[$this->i] ?? null) : null;

        $sections = array_map(fn ($s) => [
            $s[0], array_map(fn ($l) => Chords::parse($l), $s[1]),
        ], $song['sections']);

        return view('livewire.setlists.show', [
            'song' => $song,
            'next' => $next,
            'prev' => $prev,
            'sections' => $sections,
            'transition' => $saved ? Resolver::resolve($song, $next, $saved) + ['saved' => $saved] : null,
            'draftView' => $this->draft && $next ? Resolver::resolve($song, $next, $this->draft) : null,
            'styles' => Resolver::STYLES,
            'diatonic' => Resolver::diatonic($song['key']),
            'last' => Resolver::lastChord($song),
        ]);
    }
}
