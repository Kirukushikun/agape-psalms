<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Livewire\Setlists\Index;
use App\Livewire\Songs\Show;
use App\Models\Setlist;
use App\Models\SetlistSong;
use App\Models\Song;
use App\Models\User;
use App\Services\Setlists;
use Livewire\Livewire;
use Tests\TestCase;

class SetlistsTest extends TestCase
{
    private Setlist $sunday;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-22');
        $this->seed(\Database\Seeders\DemoSeeder::class);
        $this->signIn();
        $this->sunday = Setlist::firstWhere('name', 'Sunday service');
    }

    private function titles(Setlist $s): array
    {
        return $s->items()->with('song')->get()->pluck('song.title')->all();
    }

    private function item(string $title): SetlistSong
    {
        return $this->sunday->items()->whereHas('song', fn ($q) => $q->where('title', $title))->first();
    }

    public function test_a_setlist_has_a_song_leader_chosen_when_it_is_made_or_edited(): void
    {
        $ana = User::where('name', 'Ana')->firstOrFail();
        $grace = User::where('name', 'Grace')->firstOrFail();

        Livewire::test(Index::class)->call('startNew')->set('name', 'Youth night')->set('date', '2027-02-07')->set('leaderId', $ana->id)->call('saveSetlist')->assertHasNoErrors();
        $made = Setlist::firstWhere('name', 'Youth night');
        $this->assertSame($ana->id, $made->leader_user_id);
        $this->get('/setlists')->assertSee('Worship leader')->assertSee('Ana');

        Livewire::test(Index::class)->call('startEdit', $made->id)->assertSet('leaderId', $ana->id)->set('leaderId', $grace->id)->call('saveSetlist');
        $this->assertSame($grace->id, $made->fresh()->leader_user_id);

        Livewire::test(Index::class)->call('startEdit', $made->id)->set('leaderId', 0)->call('saveSetlist');   // nobody
        $this->assertNull($made->fresh()->leader_user_id);
        Livewire::test(Index::class)->call('startNew')->set('name', 'X')->set('date', '2027-02-08')->set('leaderId', 99999)->call('saveSetlist');
        $this->assertNull(Setlist::firstWhere('name', 'X')->leader_user_id);   // not a person on the team
    }

    public function test_several_songs_can_be_added_at_once_and_the_list_is_grouped_by_letter(): void
    {
        $free = Song::orderBy('id')->get()->reject(fn ($s) => $this->sunday->items()->where('song_id', $s->id)->exists())->values();
        $before = $this->sunday->items()->count();

        $page = Livewire::test(Index::class)->assertSeeHtml('class="pk-lh"');
        $page->call('addSongs', $this->sunday->id, [$free[1]->id, $free[0]->id, $free[1]->id, 999999])->assertDispatched('toast', message: 'Added 2 songs');
        $this->assertSame($before + 2, $this->sunday->items()->count());
        $this->assertSame([$free[1]->id, $free[0]->id], $this->sunday->items()->reorder("position", "desc")->limit(2)->pluck('song_id')->reverse()->values()->all());   // ticked order

        $this->signIn(Role::Member);
        Livewire::test(Index::class)->call('addSongs', $this->sunday->id, [$free[2]->id])->assertForbidden();
    }

    public function test_it_lists_the_next_service_open_with_its_songs_in_order(): void
    {
        $this->get('/setlists')->assertOk()->assertSee('Sunday service')->assertSeeInOrder(
            ['Come Thou Fount', 'Holy, Holy, Holy', 'Amazing Grace', 'It Is Well'],
        )->assertSee('New Year prayer night')->assertSee('First Sunday')->assertSee('4 songs');
    }

    public function test_tapping_a_later_service_opens_it(): void
    {
        Livewire::test(Index::class)->call('expand', Setlist::firstWhere('name', 'First Sunday')->id)
            ->assertSee('First Sunday')->assertViewHas('items', fn ($items) => $items->count() === 2);
    }

    public function test_dragging_a_song_reorders_it_and_keeps_its_key(): void
    {
        Livewire::test(Index::class)->call('sortSong', $this->item('It Is Well')->id, 0);

        $this->assertSame(['It Is Well', 'Come Thou Fount', 'Holy, Holy, Holy', 'Amazing Grace'], $this->titles($this->sunday));
        $this->assertSame([0, 1, 2, 3], $this->sunday->items()->pluck('position')->all());
        $this->assertSame('C', $this->sunday->items()->first()->key());
    }

    public function test_move_clamps_and_ignores_unknown_items(): void
    {
        $svc = app(Setlists::class);
        $svc->move($this->sunday, $this->item('Come Thou Fount')->id, 99);
        $this->assertSame('Come Thou Fount', $this->titles($this->sunday)[3]);
        $svc->move($this->sunday, 99999, 0);
        $this->assertCount(4, $this->titles($this->sunday));
    }

    public function test_adding_a_song_goes_at_the_end_and_never_twice(): void
    {
        $svc = app(Setlists::class);
        $way = Song::firstWhere('slug', 'way-maker');

        $this->assertNotNull($svc->addSong($this->sunday, $way));
        $this->assertNull($svc->addSong($this->sunday, $way));
        $this->assertSame('Way Maker', last($this->titles($this->sunday)));
        $this->assertSame([0, 1, 2, 3, 4], $this->sunday->items()->pluck('position')->all());
    }

    public function test_adding_from_the_sheet_reports_duplicates(): void
    {
        $oceans = Song::firstWhere('slug', 'oceans');
        Livewire::test(Index::class)->call('addSong', $this->sunday->id, $oceans->id)->assertDispatched('toast', message: 'Added Oceans')
            ->call('addSong', $this->sunday->id, $oceans->id)->assertDispatched('toast', message: 'Oceans is already in this setlist');
    }

    public function test_removing_a_song_closes_the_gap_and_takes_its_transition_with_it(): void
    {
        $hhh = $this->item('Holy, Holy, Holy');
        $hhh->transition()->create(['into_section' => 'Verse 1', 'style' => 'dom']);

        app(Setlists::class)->removeSong($hhh);

        $this->assertSame(['Come Thou Fount', 'Amazing Grace', 'It Is Well'], $this->titles($this->sunday));
        $this->assertSame([0, 1, 2], $this->sunday->items()->pluck('position')->all());
        $this->assertDatabaseCount('setlist_transitions', 0);
    }

    public function test_the_x_on_a_song_removes_it_from_the_open_setlist(): void
    {
        $this->get('/setlists')->assertOk()->assertSee('aria-label="Remove Holy, Holy, Holy"', false);

        Livewire::test(Index::class)->call('removeSong', $this->item('Holy, Holy, Holy')->id);

        $this->assertSame(['Come Thou Fount', 'Amazing Grace', 'It Is Well'], $this->titles($this->sunday));
    }

    public function test_make_edit_and_delete_a_setlist(): void
    {
        $c = Livewire::test(Index::class)->call('startNew')->assertDispatched('open-sheet')
            ->set('name', '')->call('saveSetlist')->assertHasErrors('name')
            ->set('name', 'Youth night')->set('date', 'soon')->call('saveSetlist')->assertHasErrors('date')
            ->set('date', '2027-01-10')->call('saveSetlist')->assertHasNoErrors()->assertDispatched('toast', message: 'Setlist created');

        $made = Setlist::firstWhere('name', 'Youth night');
        $this->assertSame('2027-01-10', $made->service_date->toDateString());
        $this->assertSame(auth()->id(), $made->created_by);
        $c->assertSet('open', $made->id);

        $c->call('startEdit', $made->id)->assertSet('name', 'Youth night')->set('name', 'Youth night 2')->call('saveSetlist');
        $this->assertSame('Youth night 2', $made->fresh()->name);

        $c->call('startEdit', $made->id)->call('deleteSetlist');
        $this->assertNull(Setlist::find($made->id));
    }

    public function test_a_setlist_dated_in_the_past_shows_under_past(): void
    {
        Livewire::test(Index::class)->call('show', 'past')->assertSee('No past setlists yet');

        $this->travelTo('2027-01-05');
        Livewire::test(Index::class)->call('show', 'past')->assertSee('Sunday service')->assertSee('New Year prayer night')->assertDontSee('No past setlists yet');
        Livewire::test(Index::class)->assertSee('No upcoming setlists');
    }

    public function test_tabs(): void
    {
        Livewire::test(Index::class)
            ->assertSet('tab', 'upcoming')
            ->call('show', 'past')->assertSet('tab', 'past')
            ->call('show', 'bogus')->assertSet('tab', 'upcoming');
    }

    public function test_members_see_setlists_but_cannot_change_them(): void
    {
        $this->signIn(Role::Member);

        $this->get('/setlists')->assertOk()->assertSee('Come Thou Fount')->assertDontSee('Add a song')->assertDontSee('aria-label="New setlist"', false);
        Livewire::test(Index::class)->call('sortSong', $this->item('It Is Well')->id, 0)->assertForbidden();
        Livewire::test(Index::class)->call('removeSong', $this->item('It Is Well')->id)->assertForbidden();
        Livewire::test(Index::class)->call('startNew')->assertForbidden();
        Livewire::test(Index::class)->call('addSong', $this->sunday->id, Song::first()->id)->assertForbidden();
        $this->assertSame(['Come Thou Fount', 'Holy, Holy, Holy', 'Amazing Grace', 'It Is Well'], $this->titles($this->sunday));
    }

    public function test_the_library_hero_is_the_next_real_setlist(): void
    {
        $this->get('/')->assertSee('Next up · Sun 27 Dec')->assertSee('Sunday service')->assertSee('4 songs')->assertDontSee(' min<');
        $this->sunday->update(['leader_user_id' => User::factory()->create(['name' => 'Grace'])->id]);
        $this->get('/')->assertSee('Worship leader <b style="color:var(--acc);font-weight:600">Grace</b>', false);
        $this->travelTo('2027-02-01');
        $this->get('/')->assertDontSee('Next up');
    }

    public function test_a_song_can_be_added_to_a_setlist_from_its_chart(): void
    {
        $song = Song::firstWhere('slug', 'oceans');
        Livewire::test(Show::class, ['song' => $song])->call('addToSetlist', $this->sunday->id)->assertDispatched('toast', message: 'Added to Sunday service')
            ->call('addToSetlist', $this->sunday->id)->assertDispatched('toast', message: 'Already in Sunday service');

        $this->signIn(Role::Member);
        Livewire::test(Show::class, ['song' => $song])->call('addToSetlist', $this->sunday->id)->assertForbidden();
    }

    public function test_a_leader_sets_the_key_and_is_marked_used(): void
    {
        $item = $this->item('Amazing Grace');
        $mark = User::firstWhere('name', 'Mark');   // seeded: F for every song

        app(Setlists::class)->setLeader($item, $mark);
        $this->assertSame('F', $item->fresh()->key());
        $this->assertSame($mark->id, $item->fresh()->leader_user_id);
        $this->assertTrue($item->song->leaderKeys()->where('user_id', $mark->id)->first()->last_used_at->isToday());

        app(Setlists::class)->setLeader($item, null);
        $this->assertSame('G', $item->fresh()->key());
    }
}
