<?php

namespace Tests\Feature;

use App\Livewire\Library\Index;
use App\Support\SampleData;
use Livewire\Livewire;
use Tests\TestCase;

class LibraryTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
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
