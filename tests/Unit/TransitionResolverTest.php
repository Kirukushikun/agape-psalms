<?php

namespace Tests\Unit;

use App\Services\TransitionResolver as R;
use App\Support\SampleData;
use PHPUnit\Framework\TestCase;

class TransitionResolverTest extends TestCase
{
    private function song(string $title): array
    {
        return ['title' => $title] + SampleData::charts()[$title];
    }

    public function test_last_and_first_chords_are_read_from_the_chart(): void
    {
        $this->assertSame('D', R::lastChord($this->song('Come Thou Fount')));
        $this->assertSame('G', R::lastChord($this->song('Amazing Grace')));
        $this->assertSame('C', R::lastChord($this->song('It Is Well')));
        $this->assertSame('C', R::firstChord($this->song('It Is Well'), 0));
        $this->assertSame('C', R::firstChord($this->song('It Is Well'), 1)); // Refrain
        $this->assertSame('G', R::firstChord($this->song('Amazing Grace'), 0));
    }

    public function test_dominant_into_amazing_grace_from_d(): void
    {
        $this->assertSame(['D', 'D7', 'G'], R::suggest('D', 'G', 'dom', 'G'));
    }

    public function test_every_style(): void
    {
        $this->assertSame(['D', 'G'], R::suggest('D', 'G', 'dir', 'G'));
        $this->assertSame(['G', 'C', 'D', 'G'], R::suggest('G', 'G', 'dir', 'G'));  // same chord: walk it in
        $this->assertSame(['D', 'Am', 'D', 'G'], R::suggest('D', 'G', 'pivot', 'G'));
        $this->assertSame(['D', 'Dsus', 'D', 'G'], R::suggest('D', 'G', 'lift', 'G'));
    }

    public function test_flat_keys_are_spelled_with_flats(): void
    {
        $this->assertSame(['C', 'F7', 'Bb'], R::suggest('C', 'Bb', 'dom', 'Bb'));
        $this->assertSame('Eb', R::note('Bb', 5, 'Bb'));
        $this->assertSame('B', R::note('A#', 1, 'G'));
    }

    public function test_diatonic_chords_of_a_key(): void
    {
        $this->assertSame(['G', 'Am', 'Bm', 'C', 'D', 'Em', 'D7'], R::diatonic('G'));
        $this->assertSame(['F', 'Gm', 'Am', 'Bb', 'C', 'Dm', 'C7'], R::diatonic('F'));
    }

    public function test_custom_chords_are_split_on_any_separator(): void
    {
        $this->assertSame(['D', 'Bm', 'A/C#', 'G'], R::parseCustom('D - Bm, A/C#  G'));
        $this->assertSame([], R::parseCustom('  '));
    }

    public function test_resolve_uses_the_section_not_a_fixed_chord(): void
    {
        $t = ['from' => null, 'into' => 'Verse 1', 'style' => 'dom'];
        $r = R::resolve($this->song('Holy, Holy, Holy'), $this->song('Amazing Grace'), $t);
        $this->assertSame(['D', 'D7', 'G'], $r['chords']);
        $this->assertFalse($r['lost']);

        // The next song is swapped for It Is Well (in C, no "Verse 1" chord of G): the target moves with it.
        $r = R::resolve($this->song('Holy, Holy, Holy'), $this->song('It Is Well'), $t);
        $this->assertSame(['D', 'G7', 'C'], $r['chords']);
    }

    public function test_a_missing_section_falls_back_to_the_first_and_says_so(): void
    {
        $t = ['from' => null, 'into' => 'Refrain', 'style' => 'dom'];
        $r = R::resolve($this->song('Holy, Holy, Holy'), $this->song('Amazing Grace'), $t);
        $this->assertTrue($r['lost']);
        $this->assertSame('Verse 1', $r['into']);

        $r = R::resolve($this->song('Holy, Holy, Holy'), $this->song('It Is Well'), $t);
        $this->assertFalse($r['lost']);
        $this->assertSame('Refrain', $r['into']);
    }

    public function test_a_chosen_from_chord_is_kept(): void
    {
        $r = R::resolve($this->song('Holy, Holy, Holy'), $this->song('Amazing Grace'), ['from' => 'A', 'into' => 'Verse 1', 'style' => 'dom']);
        $this->assertSame(['A', 'D7', 'G'], $r['chords']);
    }

    public function test_custom_chords_stay_as_typed_and_are_flagged_when_the_next_song_changes(): void
    {
        $t = ['from' => null, 'into' => 'Verse 1', 'style' => 'custom', 'custom' => 'D - Bm - A', 'forTitle' => 'Amazing Grace', 'forKey' => 'G'];
        $same = R::resolve($this->song('Holy, Holy, Holy'), $this->song('Amazing Grace'), $t);
        $this->assertSame(['D', 'Bm', 'A'], $same['chords']);
        $this->assertFalse($same['stale']);

        $other = R::resolve($this->song('Holy, Holy, Holy'), $this->song('It Is Well'), $t);
        $this->assertSame(['D', 'Bm', 'A'], $other['chords']);
        $this->assertTrue($other['stale']);
    }
}
