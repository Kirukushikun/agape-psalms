<?php

namespace Tests\Unit;

use App\Enums\SectionType;
use App\Services\ChordPro;
use PHPUnit\Framework\TestCase;

class ChordProTest extends TestCase
{
    public function test_reads_directives_and_environments(): void
    {
        $c = ChordPro::parse("{title: Amazing Grace}\n{artist: John Newton}\n{key: G}\n{start_of_verse}\n[G]Amazing [G7]grace\nThat [G]saved\n{end_of_verse}\n{start_of_chorus}\n[C]Sing it\n{end_of_chorus}\n");

        $this->assertSame(['title' => 'Amazing Grace', 'artist' => 'John Newton', 'key' => 'G'], $c['meta']);
        $this->assertCount(2, $c['sections']);
        $this->assertSame(SectionType::Verse, $c['sections'][0]['type']);
        $this->assertSame(['[G]Amazing [G7]grace', 'That [G]saved'], $c['sections'][0]['lines']);
        $this->assertSame(SectionType::Chorus, $c['sections'][1]['type']);
    }

    public function test_a_solo_section_stays_a_solo(): void
    {
        $c = ChordPro::parse("{start_of_solo}\n[G]la la\n{end_of_solo}\n");

        $this->assertSame(SectionType::Solo, $c['sections'][0]['type']);
        $this->assertSame('Solo', SectionType::Solo->label());
        $this->assertSame('solo', SectionType::Solo->directive());
    }

    public function test_round_trip_keeps_everything(): void
    {
        $chart = [
            'meta' => ['title' => 'Way Maker', 'artist' => 'Sinach', 'key' => 'E', 'tempo' => '68', 'time' => '4/4'],
            'sections' => [
                ['type' => SectionType::Intro, 'lines' => ['[E]   [B]   [C#m]']],
                ['type' => SectionType::Verse, 'lines' => ['[E]You are here', 'Moving in our [B]midst']],
                ['type' => SectionType::Pre, 'lines' => ['[A]Lift it up']],
                ['type' => SectionType::Chorus, 'lines' => ['[E]Way maker', '[B]Miracle worker']],
                ['type' => SectionType::Bridge, 'lines' => ['[C#m]Even when I [A]cannot see']],
                ['type' => SectionType::Tag, 'lines' => ['[E]You are [B]here']],
                ['type' => SectionType::Outro, 'lines' => ['[E]']],
            ],
        ];

        $this->assertEquals($chart, ChordPro::parse(ChordPro::render($chart)));
        $this->assertSame(ChordPro::render($chart), ChordPro::render(ChordPro::parse(ChordPro::render($chart))));
    }

    public function test_pasted_text_with_headings_and_blank_lines(): void
    {
        $c = ChordPro::parse("[Verse 1]\n[G]Amazing grace\nHow sweet\n\n[Chorus]\n[C]Sing\n\nVerse 2:\n[G]Twas grace\n");

        $this->assertSame([SectionType::Verse, SectionType::Chorus, SectionType::Verse], array_column($c['sections'], 'type'));
        $this->assertSame(['[G]Amazing grace', 'How sweet'], $c['sections'][0]['lines']);
    }

    public function test_chords_over_lyrics_are_folded_into_the_words(): void
    {
        $c = ChordPro::parse("Verse 1\nG       G7      C\nAmazing grace how sweet\n");

        $this->assertSame(['[G]Amazing [G7]grace ho[C]w sweet'], $c['sections'][0]['lines']);
    }

    public function test_a_chord_row_with_no_words_is_an_instrumental_line(): void
    {
        $c = ChordPro::parse("[Intro]\nG  C  D\n\n[Verse]\nG   C\nWords here\n");

        $this->assertSame(SectionType::Intro, $c['sections'][0]['type']);
        $this->assertSame(['[G]   [C]   [D]'], $c['sections'][0]['lines']);
        $this->assertSame(['[G]Word[C]s here'], $c['sections'][1]['lines']);
    }

    public function test_a_lyric_that_looks_like_a_label_word_is_kept(): void
    {
        $c = ChordPro::parse("[G]Chorus of angels\nA verse of grace\n");

        $this->assertSame(['[G]Chorus of angels', 'A verse of grace'], $c['sections'][0]['lines']);
    }

    public function test_comment_directive_starts_a_section_and_bom_and_crlf_are_fine(): void
    {
        $c = ChordPro::parse("\xEF\xBB\xBF{t: X}\r\n{c: Chorus}\r\n[G]One\r\n");

        $this->assertSame('X', $c['meta']['title']);
        $this->assertSame(SectionType::Chorus, $c['sections'][0]['type']);
        $this->assertSame(['[G]One'], $c['sections'][0]['lines']);
    }

    public function test_plain_lyrics_and_key_guess(): void
    {
        $s = [['type' => SectionType::Verse, 'lines' => ['[Bb]Hello [F]there', '[F]   [Bb]']]];

        $this->assertSame('Hello there', ChordPro::plain($s));
        $this->assertSame('Bb', ChordPro::guessKey($s));
        $this->assertNull(ChordPro::guessKey([['type' => SectionType::Verse, 'lines' => ['no chords']]]));
    }

    public function test_empty_input_gives_an_empty_chart(): void
    {
        $this->assertSame(['meta' => [], 'sections' => []], ChordPro::parse("  \n\n"));
    }
}
