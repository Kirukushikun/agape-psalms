<?php

namespace Tests\Unit;

use App\Services\Chords;
use PHPUnit\Framework\TestCase;

class ChordWordsTest extends TestCase
{
    private function words(string $line): array
    {
        return Chords::words(Chords::parse($line));
    }

    public function test_a_chord_inside_a_word_keeps_the_word_together(): void
    {
        $this->assertSame([
            [['G', 'How ']],
            [['', 'grace ']],
            [['', 'ap'], ['A', 'pear']],
        ], $this->words('[G]How grace ap[A]pear'));
    }

    public function test_every_word_can_wrap_even_in_a_long_stretch_with_no_chords(): void
    {
        $this->assertSame([[['D', 'Come, ']], [['', 'Thou ']], [['', 'Fount']]], $this->words('[D]Come, Thou Fount'));
    }

    public function test_a_chord_over_a_space_or_at_the_end_stands_alone_or_joins_the_last_word(): void
    {
        $this->assertSame([[['', 'grace ']], [['G', ' ']], [['', 'now'], ['D', '']]], $this->words('grace [G] now[D]'));
    }

    public function test_nothing_is_lost(): void
    {
        $line = '[Em]Through [C]many dan[G]gers, toils and [D/F#]snares';
        $text = implode('', array_map(fn ($w) => implode('', array_column($w, 1)), $this->words($line)));
        $chords = array_values(array_filter(array_merge(...array_map(fn ($w) => array_column($w, 0), $this->words($line)))));
        $this->assertSame('Through many dangers, toils and snares', $text);
        $this->assertSame(['Em', 'C', 'G', 'D/F#'], $chords);
    }
}
