<?php

namespace Tests\Feature;

use App\Livewire\Setlists\Index;
use App\Support\SampleSetlist;
use Livewire\Livewire;
use Tests\TestCase;

class SetlistsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->signIn();
    }

    public function test_it_lists_sundays_four_songs_in_order(): void
    {
        $this->get('/setlists')->assertOk()->assertSee('Sunday service')->assertSeeInOrder(
            ['Come Thou Fount', 'Holy, Holy, Holy', 'Amazing Grace', 'It Is Well'],
        )->assertSee('New Year prayer night')->assertSee('First Sunday');
    }

    public function test_dragging_a_song_reorders_it_and_keeps_its_key(): void
    {
        Livewire::test(Index::class)->call('sortSong', 'It Is Well', 0);

        $songs = SampleSetlist::songs();
        $this->assertSame(['It Is Well', 'Come Thou Fount', 'Holy, Holy, Holy', 'Amazing Grace'], array_column($songs, 0));
        $this->assertSame('C', $songs[0][1]);
    }

    public function test_order_survives_a_reload_within_the_session(): void
    {
        $this->withSession([])->get('/setlists');
        SampleSetlist::move('Amazing Grace', 1);
        $this->assertSame('Amazing Grace', SampleSetlist::songs()[1][0]);
        SampleSetlist::reset();
        $this->assertSame('Holy, Holy, Holy', SampleSetlist::songs()[1][0]);
    }

    public function test_move_clamps_and_ignores_unknown_titles(): void
    {
        SampleSetlist::move('Come Thou Fount', 99);
        $this->assertSame('Come Thou Fount', SampleSetlist::songs()[3][0]);
        SampleSetlist::move('Nope', 0);
        $this->assertCount(4, SampleSetlist::songs());
    }

    public function test_tabs_and_the_offline_switch(): void
    {
        Livewire::test(Index::class)
            ->assertSet('tab', 'upcoming')->assertSet('offline', true)
            ->call('toggleOffline')->assertSet('offline', false)
            ->call('show', 'past')->assertSee('No past setlists yet')->assertDontSee('Sunday service')
            ->call('show', 'bogus')->assertSet('tab', 'upcoming');
    }
}
