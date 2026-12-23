<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Livewire\Library\Index;
use App\Models\Setlist;
use App\Models\Song;
use App\Support\SampleData;
use Livewire\Livewire;
use Tests\TestCase;

class LibraryTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\DemoSeeder::class);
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

    public function test_the_row_menu_offers_the_song_actions_to_editors(): void
    {
        Livewire::test(Index::class)->call('openMenu', 'amazing-grace')->assertDispatched('open-sheet', name: 'rowmenu')
            ->assertSee('Add to setlist')->assertSee('Delete song')->assertSee('Request practice tracks')->assertSee('Open chart');
    }

    public function test_a_member_sees_no_add_or_delete_in_the_row_menu(): void
    {
        $this->signIn(Role::Member);
        Livewire::test(Index::class)->call('openMenu', 'amazing-grace')->assertSee('Request practice tracks')
            ->assertDontSee('Add to setlist')->assertDontSee('Delete song');
        Livewire::test(Index::class)->call('openMenu', 'amazing-grace')->call('pickSetlist')->assertForbidden();
        Livewire::test(Index::class)->call('openMenu', 'amazing-grace')->call('deleteSong')->assertForbidden();
        $this->assertNotNull(Song::firstWhere('slug', 'amazing-grace'));
    }

    public function test_adding_a_song_from_the_row_menu_puts_it_at_the_end_of_a_setlist(): void
    {
        $setlist = Setlist::whereDate('service_date', '>=', today())->orderBy('service_date')->first();
        $before = $setlist->items()->count();
        $c = Livewire::test(Index::class)->call('openMenu', 'oceans')->call('pickSetlist')->assertSee($setlist->name)
            ->call('addToSetlist', $setlist->id)->assertDispatched('toast')->assertDispatched('close-sheet');
        $this->assertSame($before + 1, $setlist->items()->count());
        $c->call('openMenu', 'oceans')->call('pickSetlist')->call('addToSetlist', $setlist->id)->assertDispatched('toast', message: "Already in {$setlist->name}");
        $this->assertSame($before + 1, $setlist->items()->count());
    }

    public function test_deleting_a_song_from_the_row_menu(): void
    {
        Livewire::test(Index::class)->call('openMenu', 'oceans')->call('deleteSong')->assertDispatched('close-sheet')->assertDontSee('Oceans');
        $this->assertNull(Song::firstWhere('slug', 'oceans'));
    }

    public function test_a_song_with_a_ready_practice_track_shows_the_beat_icon(): void
    {
        Livewire::test(Index::class)->assertDontSee('Has practice tracks');

        $song = Song::first();
        \App\Models\SongRequest::create(['title' => 'T', 'requested_by' => auth()->id(), 'source' => 'link', 'status' => 'pending'])->songs()->attach($song->id);
        Livewire::test(Index::class)->assertDontSee('Has practice tracks');   // not ready yet

        \App\Models\SongRequest::query()->update(['status' => 'ready']);
        Livewire::test(Index::class)->assertSee('Has practice tracks');
    }
}
