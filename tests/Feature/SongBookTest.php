<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Enums\SectionType;
use App\Livewire\Songs\Create;
use App\Livewire\Songs\Show;
use App\Models\Song;
use App\Services\ChordPro;
use App\Services\SongBook;
use Livewire\Livewire;
use Tests\TestCase;

class SongBookTest extends TestCase
{
    private SongBook $book;

    protected function setUp(): void
    {
        parent::setUp();
        $this->book = app(SongBook::class);
        $this->signIn(Role::Editor);
    }

    private function makeSong(string $title = 'Way Maker', ?array $sections = null): Song
    {
        return $this->book->create(['title' => $title, 'artist' => 'Sinach', 'key' => 'E'], $sections ?? [
            ['type' => SectionType::Verse, 'lines' => ['[E]You are here', '[B]Moving']],
            ['type' => SectionType::Chorus, 'lines' => ['[E]Way maker']],
            ['type' => SectionType::Verse, 'lines' => ['[E]Second verse']],
        ]);
    }

    public function test_verse_numbers_come_from_position_and_renumber(): void
    {
        $song = $this->makeSong();
        $this->assertSame(['Verse 1', 'Chorus', 'Verse 2'], array_column($this->book->chart($song), 'label'));

        // insert a verse at the start: the later ones renumber, nothing stored changes
        $chart = $this->book->chart($song);
        array_unshift($chart, ['type' => SectionType::Verse, 'lines' => ['[E]New first']]);
        $this->book->replaceChart($song, $chart);

        $this->assertSame(['Verse 1', 'Verse 2', 'Chorus', 'Verse 3'], array_column($this->book->chart($song), 'label'));
    }

    public function test_slugs_stay_unique(): void
    {
        $this->assertSame('way-maker', $this->makeSong()->slug);
        $this->assertSame('way-maker-2', $this->makeSong()->slug);
    }

    public function test_key_is_guessed_from_the_chords_when_not_given(): void
    {
        $song = $this->book->create(['title' => 'X'], [['type' => SectionType::Verse, 'lines' => ['[Bb]Hello']]]);
        $this->assertSame('Bb', $song->key);
        $this->assertSame('G', $this->book->create(['title' => 'Y', 'key' => 'nope'], [])->key);
    }

    public function test_searchable_lyrics_have_no_chords(): void
    {
        $this->assertSame("You are here\nMoving\nWay maker\nSecond verse", $this->makeSong()->lyrics);
    }

    public function test_export_then_import_gives_the_same_chart(): void
    {
        $song = $this->makeSong();
        $parsed = ChordPro::parse($this->book->export($song));

        $copy = $this->book->create($parsed['meta'], $parsed['sections']);
        $this->assertSame('E', $copy->key);
        $this->assertEquals($this->book->chart($song), $this->book->chart($copy));
    }

    public function test_the_editors_flat_lines_and_markers_round_trip_including_empty_sections(): void
    {
        $song = $this->makeSong('Flat', [
            ['type' => SectionType::Intro, 'lines' => ['[G]   [C]']],
            ['type' => SectionType::Verse, 'lines' => []],
            ['type' => SectionType::Chorus, 'lines' => ['[G]One', 'Two']],
        ]);
        $flat = $this->book->toFlat($this->book->chart($song));

        $this->assertSame(['[G]   [C]', '[G]One', 'Two'], $flat['lines']);
        $this->assertSame([['type' => 'intro', 'at' => 0], ['type' => 'verse', 'at' => 1], ['type' => 'chorus', 'at' => 1]], $flat['marks']);
        $this->assertEquals(
            [['type' => 'intro', 'lines' => ['[G]   [C]']], ['type' => 'verse', 'lines' => []], ['type' => 'chorus', 'lines' => ['[G]One', 'Two']]],
            $this->book->fromFlat($flat['lines'], $flat['marks']),
        );
        // words before the first marker are not lost
        $this->assertSame([['type' => 'verse', 'lines' => ['a']], ['type' => 'chorus', 'lines' => ['b']]], $this->book->fromFlat(['a', 'b'], [['type' => 'chorus', 'at' => 1]]));
    }

    public function test_saving_from_the_editor_replaces_the_chart(): void
    {
        $song = $this->makeSong();

        $this->putJson(route('songs.chart.update', $song->slug), [
            'lines' => ['[E]Changed', '[B]Chorus words'],
            'marks' => [['type' => 'verse', 'at' => 0], ['type' => 'chorus', 'at' => 1]],
        ])->assertOk()->assertJson(['saved' => true]);

        $this->assertSame(['Verse 1', 'Chorus'], array_column($this->book->chart($song), 'label'));
        $this->assertSame("Changed\nChorus words", $song->fresh()->lyrics);
    }

    public function test_saving_rejects_bad_input_and_keeps_the_old_chart(): void
    {
        $song = $this->makeSong();
        $url = route('songs.chart.update', $song->slug);

        $this->putJson($url, ['lines' => ['x'], 'marks' => [['type' => 'banana', 'at' => 0]]])->assertJsonValidationErrors('marks.0.type');
        $this->putJson($url, ['lines' => ['x'], 'marks' => [['type' => 'verse', 'at' => 5]]])->assertJsonValidationErrors('marks.0.at');
        $this->putJson($url, ['marks' => []])->assertJsonValidationErrors('lines');
        $this->assertCount(3, $this->book->chart($song));
    }

    public function test_members_can_read_and_export_but_not_edit(): void
    {
        $song = $this->makeSong();
        $this->signIn(Role::Member);

        $this->get(route('songs.show', $song->slug))->assertOk()->assertDontSee('aria-label="Edit"', false)->assertDontSee('Delete song');
        $export = $this->get(route('songs.export', $song->slug))->assertOk()->assertHeader('content-disposition');
        $this->assertStringContainsString('{title: Way Maker}', $export->streamedContent());
        $this->get(route('songs.edit', $song->slug))->assertForbidden();
        $this->get(route('songs.new'))->assertForbidden();
        $this->putJson(route('songs.chart.update', $song->slug), ['lines' => [], 'marks' => []])->assertForbidden();
        Livewire::test(Show::class, ['song' => $song])->call('delete')->assertForbidden();
        $this->assertNotNull($song->fresh());
    }

    public function test_an_editor_can_delete_a_song_and_its_chart_goes_with_it(): void
    {
        $song = $this->makeSong();

        Livewire::test(Show::class, ['song' => $song])->call('delete')->assertRedirect(route('library'));
        $this->assertDatabaseMissing('songs', ['id' => $song->id]);
        $this->assertDatabaseCount('song_sections', 0);
        $this->assertDatabaseCount('song_lines', 0);
    }

    public function test_adding_a_song_by_pasting_a_chart(): void
    {
        Livewire::test(Create::class)
            ->set('text', "{title: Pasted Song}\n{key: A}\n[Verse 1]\nA       D\nHello there\n\n[Chorus]\n[A]La la")
            ->call('save')->assertRedirect(route('songs.show', 'pasted-song'));

        $song = Song::firstWhere('slug', 'pasted-song');
        $this->assertSame('A', $song->key);
        $this->assertSame(['Verse 1', 'Chorus'], array_column($this->book->chart($song), 'label'));
        $this->assertSame('[A]Hello th[D]ere', $this->book->chart($song)[0]['lines'][0]);
        $this->assertSame($this->signInUserId(), $song->created_by);
    }

    private function signInUserId(): int
    {
        return auth()->id();
    }

    public function test_a_title_typed_wins_and_a_blank_song_goes_to_the_editor(): void
    {
        Livewire::test(Create::class)->set('title', 'Blank One')->set('key', 'D')->call('save')->assertRedirect(route('songs.edit', 'blank-one'));
        $this->assertSame('D', Song::firstWhere('slug', 'blank-one')->key);
        $this->assertSame([], $this->book->chart(Song::firstWhere('slug', 'blank-one')));
    }

    public function test_adding_needs_a_title_and_a_real_key(): void
    {
        Livewire::test(Create::class)->call('save')->assertHasErrors('title');
        Livewire::test(Create::class)->set('title', 'T')->set('key', 'H')->call('save')->assertHasErrors('key');
        $this->assertDatabaseCount('songs', 0);
    }
}
