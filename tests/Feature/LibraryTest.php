<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Livewire\Library\Index;
use App\Support\SampleData;
use Livewire\Livewire;
use Tests\TestCase;

class LibraryTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->signIn();
    }

    public function test_it_lists_every_sample_song_grouped_by_letter(): void
    {
        $this->assertCount(19, SampleData::songs());

        $c = Livewire::test(Index::class)->assertSee('All songs')->assertSee('Next up · Sun 27 Dec')->assertSee('Sunday service');
        foreach (SampleData::songs() as $s) {
            $c->assertSee($s['title'], false);
        }
        $c->assertSeeHtml('data-l="A"')->assertSeeHtml('data-l="W"')->assertDontSeeHtml('data-l="Z"');
    }

    public function test_search_matches_titles_and_artists_and_hides_the_hero(): void
    {
        Livewire::test(Index::class)
            ->set('q', 'hillsong')
            ->assertSee('Oceans')->assertDontSee('Way Maker') // Sinach, not Hillsong
            ->assertDontSee('Next up');
    }

    public function test_search_finds_a_line_of_the_song_without_the_chords_getting_in_the_way(): void
    {
        Livewire::test(Index::class)->set('q', 'amazing grace how')->assertSee('Amazing Grace');   // "[G]Amazing [G7]grace! How" in the chart
        Livewire::test(Index::class)->set('q', 'wretch like me')->assertSee('Amazing Grace');
    }

    public function test_group_by_artist(): void
    {
        Livewire::test(Index::class)->call('setBy', 'artist')->assertSeeHtml('data-l="H"')->assertSet('by', 'artist')
            ->call('setBy', 'nonsense')->assertSet('by', 'title');
    }

    public function test_a_search_with_wildcards_is_taken_literally(): void
    {
        Livewire::test(Index::class)->set('q', '%')->assertSee('No songs match');
    }

    public function test_only_editors_see_the_add_button(): void
    {
        $this->get('/')->assertSee('Add a song');
        $this->signIn(Role::Member);
        $this->get('/')->assertDontSee('Add a song');
    }

    public function test_search_with_no_match_shows_the_empty_state(): void
    {
        Livewire::test(Index::class)->set('q', 'zzzz')->assertSee('No songs match');
    }

    public function test_songs_link_to_the_chart_route(): void
    {
        $this->get('/')->assertSee(route('songs.show', 'amazing-grace'), false);
    }

    public function test_art_is_stable_per_title(): void
    {
        $this->assertSame(SampleData::art('Amazing Grace'), SampleData::art('Amazing Grace'));
        $this->assertSame('AG', SampleData::art('Amazing Grace')['ini']);
        $this->assertSame('HH', SampleData::art('Holy, Holy, Holy')['ini']);
    }
}
