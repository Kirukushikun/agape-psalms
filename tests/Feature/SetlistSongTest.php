<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Livewire\Setlists\Show;
use App\Models\Setlist;
use App\Models\SetlistSong;
use App\Models\User;
use App\Services\Setlists;
use Livewire\Livewire;
use Tests\TestCase;

class SetlistSongTest extends TestCase
{
    private Setlist $sunday;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\DemoSeeder::class);
        $this->signIn();
        $this->sunday = Setlist::firstWhere('name', 'Sunday service');
    }

    private function at(int $position)
    {
        return Livewire::test(Show::class, ['setlist' => $this->sunday, 'position' => $position]);
    }

    public function test_it_shows_the_song_with_one_progress_dash_per_song(): void
    {
        $this->get('/setlists/'.$this->sunday->id.'/2')->assertOk()->assertSee('Holy, Holy, Holy')->assertSee('Reginald Heber')
            ->assertSee('Next · ', false)->assertSee('Amazing Grace');

        $this->at(2)->assertSeeHtml('<i class=""></i><i class="on"></i><i class=""></i><i class=""></i>');
        $this->at(1)->assertSeeHtml('<i class="on"></i><i class=""></i>');
    }

    public function test_bad_positions_are_404(): void
    {
        $this->get('/setlists/'.$this->sunday->id.'/0')->assertNotFound();
        $this->get('/setlists/'.$this->sunday->id.'/5')->assertNotFound();
        $this->get('/setlists/999/1')->assertNotFound();
    }

    public function test_going_to_the_next_and_previous_song(): void
    {
        $this->at(2)->call('go', 2)->assertSet('i', 2)->assertSee('Amazing Grace')
            ->call('go', 1)->assertSet('i', 1)
            ->call('go', 99)->assertSet('i', 1)->call('go', -1)->assertSet('i', 1);
    }

    public function test_the_last_song_has_no_transition_and_says_so(): void
    {
        $this->at(4)->assertSee('Last song in the setlist')->assertDontSee('Add transition');
    }

    public function test_adding_a_transition_defaults_to_a_dominant_into_the_first_section(): void
    {
        $this->at(2)->assertSee('Add transition')
            ->call('openTransition')->assertSet('draft.style', 'dom')->assertSet('draft.into', 'Verse 1')->assertSet('draft.from', null)
            ->call('saveTransition')->assertReturned(true)->assertSet('draft', null)
            ->assertSee('Transition')->assertSeeHtml('<span>D7</span>')->assertSee('into')->assertSee('Verse 1');
    }

    public function test_from_chord_can_be_picked_and_picking_the_last_chord_clears_it(): void
    {
        $c = $this->at(2)->call('openTransition')->call('togglePick')->assertSet('draft.pick', true)
            ->call('pickFrom', 'A')->assertSet('draft.from', 'A')->assertSet('draft.pick', false);
        $c->call('pickFrom', 'D')->assertSet('draft.from', null);   // D is Holy, Holy, Holy's last chord
    }

    public function test_into_must_be_a_section_of_the_next_song(): void
    {
        $this->at(3)->call('openTransition')->assertSet('draft.into', 'Verse 1')
            ->call('setInto', 'Chorus')->assertSet('draft.into', 'Chorus')
            ->call('setInto', 'Bridge')->assertSet('draft.into', 'Chorus');   // ignored: It Is Well has no Bridge
    }

    public function test_custom_chords_need_something_typed(): void
    {
        $this->at(2)->call('openTransition')->call('setStyle', 'custom')
            ->assertSet('draft.custom', 'D - D7 - G')   // starts from the last suggestion
            ->set('draft.custom', '   ')->call('saveTransition')->assertReturned(false)->assertNotSet('draft', null)
            ->set('draft.custom', 'D - Bm - A')->call('saveTransition')->assertReturned(true)
            ->assertSeeHtml('<span>Bm</span>');
    }

    public function test_unknown_styles_are_ignored(): void
    {
        $this->at(2)->call('openTransition')->call('setStyle', 'bogus')->assertSet('draft.style', 'dom');
    }

    public function test_a_saved_transition_can_be_removed(): void
    {
        $this->at(2)->call('openTransition')->call('saveTransition')->assertDontSee('Add transition')
            ->call('openTransition')->call('removeTransition')->assertSee('Add transition');
    }

    private function move(string $title, int $to): void
    {
        $item = $this->sunday->items()->whereHas('song', fn ($q) => $q->where('title', $title))->first();
        app(Setlists::class)->move($this->sunday, $item->id, $to);
    }

    public function test_reordering_re_resolves_the_chords_for_whatever_song_is_now_next(): void
    {
        // Holy, Holy, Holy (D) -> Amazing Grace, landing on Verse 1: D, D7, G
        $this->at(2)->call('openTransition')->call('saveTransition');
        $this->at(2)->assertSeeHtml('<span>D7</span>')->assertSee('Amazing Grace');

        // It Is Well moves in between: Holy, Holy, Holy now leads into It Is Well (C): D, G7, C
        $this->move('It Is Well', 2);
        $this->at(2)->assertSee('It Is Well')->assertSeeHtml('<span>G7</span>')->assertDontSeeHtml('<span>D7</span>');
    }

    public function test_a_transition_into_a_section_the_new_next_song_lacks_falls_back_with_a_warning(): void
    {
        // Amazing Grace -> It Is Well, landing on its Refrain
        $this->at(3)->call('openTransition')->call('setInto', 'Chorus')->call('saveTransition');
        $this->at(3)->assertSeeHtml('<span>G7</span>')->assertSee('Chorus')->assertDontSee('has no Chorus');

        // Come Thou Fount moves in after Amazing Grace: it has no Chorus
        $this->move('Come Thou Fount', 2);
        $this->at(2)->assertSee('Come Thou Fount has no Chorus, so this lands on Verse 1.');
    }

    public function test_custom_chords_are_flagged_when_the_next_song_changed(): void
    {
        $this->at(3)->call('openTransition')->call('setStyle', 'custom')->set('draft.custom', 'C - G7')->call('saveTransition');
        $this->at(3)->assertDontSee('Check it still fits');

        $this->move('Come Thou Fount', 2);   // HHH, AG, CTF, IIW: Amazing Grace now leads into Come Thou Fount
        $this->at(2)->assertSee('Written for It Is Well in C. Check it still fits.')->assertSeeHtml('<span>G7</span>');
    }

    public function test_a_transition_on_the_song_that_becomes_last_is_dormant_not_lost(): void
    {
        $this->at(3)->call('openTransition')->call('saveTransition');
        $this->move('Amazing Grace', 3);   // Amazing Grace is now last
        $this->at(4)->assertSee('Last song in the setlist')->assertDontSee('Add transition');
        $this->assertDatabaseCount('setlist_transitions', 1);

        $this->move('Amazing Grace', 0);   // and first again: it leads somewhere, so the recipe is back
        $this->at(1)->assertSee('Transition')->assertDontSee('Add transition');
    }

    public function test_editors_change_the_key_for_everyone_and_the_chart_follows(): void
    {
        $this->at(3)->assertSeeHtml('<span class="ch">G7</span>')
            ->call('keyUp')->assertSeeHtml('<span class="ch">Ab7</span>')->assertSee('Ab');
        $this->assertSame('Ab', SetlistSong::whereHas('song', fn ($q) => $q->where('title', 'Amazing Grace'))->first()->key());

        // the song's own key is untouched, and putting the key back clears the override
        $this->at(3)->call('keyDown');
        $this->assertNull(SetlistSong::whereHas('song', fn ($q) => $q->where('title', 'Amazing Grace'))->first()->key_override);
    }

    public function test_the_songs_either_side_are_drawn_off_screen_for_a_quick_swipe(): void
    {
        $this->at(2)->assertSeeHtml('class="slghost l"')->assertSeeHtml('class="slghost r"')
            ->assertSeeInOrder(['slghost l', 'Come Thou Fount', 'slghost r', 'Amazing Grace', 'Holy, Holy, Holy']);
        $this->at(1)->assertDontSeeHtml('class="slghost l"')->assertSeeHtml('class="slghost r"');
    }

    public function test_a_quick_key_and_capo_save_goes_to_the_song_it_was_made_on(): void
    {
        $grace = SetlistSong::whereHas('song', fn ($q) => $q->where('title', 'Amazing Grace'))->first();

        // saved after a swipe has already moved the page to another song
        $this->at(3)->call('go', 0)->call('quick', $grace->id, 'A', 2)->assertSet('i', 0);
        $this->assertSame('A', $grace->fresh()->key());
        $this->assertSame(2, \App\Models\UserSongSetting::where('song_id', $grace->song_id)->value('capo'));

        $this->at(3)->call('quick', $grace->id, 'H', 9);   // not a key; capo kept within 0-7
        $this->assertSame('A', $grace->fresh()->key());
        $this->assertSame(7, \App\Models\UserSongSetting::where('song_id', $grace->song_id)->value('capo'));

        $this->at(3)->call('quick', 99999, 'C', 0);        // not in this setlist: nothing happens
        $this->assertSame('A', $grace->fresh()->key());
    }

    public function test_members_quick_save_keeps_the_capo_but_not_the_key(): void
    {
        $this->signIn(Role::Member);
        $grace = SetlistSong::whereHas('song', fn ($q) => $q->where('title', 'Amazing Grace'))->first();
        $this->at(3)->call('quick', $grace->id, 'A', 3)->assertDispatched('toast');
        $this->assertNull($grace->fresh()->key_override);
        $this->assertSame(3, \App\Models\UserSongSetting::where('song_id', $grace->song_id)->value('capo'));
    }

    public function test_members_cannot_change_the_setlist_key_but_keep_their_own_capo(): void
    {
        $this->signIn(Role::Member);
        $this->at(3)->call('keyUp')->assertDispatched('toast')->assertSeeHtml('<span class="ch">G7</span>')
            ->call('capoUp')->call('capoUp')->call('capoUp')->assertSeeHtml('<b class="cv">3</b>');
        $this->assertNull(SetlistSong::whereHas('song', fn ($q) => $q->where('title', 'Amazing Grace'))->first()->key_override);
        $this->at(3)->call('useLeader', User::firstWhere('name', 'Mark')->id)->assertForbidden();
        $this->at(3)->call('openTransition')->call('saveTransition')->assertForbidden();
    }

    public function test_a_leader_chosen_here_sets_the_key_and_is_named(): void
    {
        $mark = User::firstWhere('name', 'Mark');
        $this->at(3)->call('useLeader', $mark->id)->assertSee("Mark's key", false)->assertSeeHtml('<span class="ch">Bb</span>');   // F: C becomes Bb
    }

    public function test_removing_the_song_from_the_setlist(): void
    {
        $this->at(2)->call('removeFromSetlist')->assertRedirect(route('setlists', ['s' => $this->sunday->id]));
        $this->assertSame(3, $this->sunday->items()->count());
    }
}
