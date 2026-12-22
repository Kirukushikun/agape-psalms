<?php

namespace Tests\Feature;

use App\Livewire\Setlists\Show;
use App\Support\SampleSetlist;
use Livewire\Livewire;
use Tests\TestCase;

class SetlistSongTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->signIn();
    }

    private function at(int $position)
    {
        return Livewire::test(Show::class, ['setlist' => 1, 'position' => $position]);
    }

    public function test_it_shows_the_song_with_one_progress_dash_per_song(): void
    {
        $this->get('/setlists/1/2')->assertOk()->assertSee('Holy, Holy, Holy')->assertSee('Reginald Heber')
            ->assertSee('Next · ', false)->assertSee('Amazing Grace');

        $this->at(2)->assertSeeHtml('<i class=""></i><i class="on"></i><i class=""></i><i class=""></i>');
        $this->at(1)->assertSeeHtml('<i class="on"></i><i class=""></i>');
    }

    public function test_bad_positions_are_404(): void
    {
        $this->get('/setlists/1/0')->assertNotFound();
        $this->get('/setlists/1/5')->assertNotFound();
        $this->get('/setlists/9/1')->assertNotFound();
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
            ->call('setInto', 'Refrain')->assertSet('draft.into', 'Refrain')
            ->call('setInto', 'Chorus')->assertSet('draft.into', 'Refrain');   // ignored: It Is Well has no Chorus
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

    public function test_reordering_re_resolves_the_chords_for_whatever_song_is_now_next(): void
    {
        // Amazing Grace -> It Is Well, landing on its Refrain
        $this->at(3)->call('openTransition')->call('setInto', 'Refrain')->call('saveTransition');
        $this->at(3)->assertSeeHtml('<span>G7</span>')->assertSee('Refrain');

        // It Is Well moves to the front: the slot after position 3 is now Holy, Holy, Holy -> Amazing Grace
        SampleSetlist::move('It Is Well', 0);
        $this->at(3)->assertSee('Amazing Grace')                           // the new next song
            ->assertSee('Amazing Grace has no Refrain, so this lands on Verse 1.')
            ->assertSeeHtml('<span>D7</span>');                             // D, D7, G
    }

    public function test_custom_chords_are_flagged_when_the_next_song_changed(): void
    {
        $this->at(3)->call('openTransition')->call('setStyle', 'custom')->set('draft.custom', 'C - G7')->call('saveTransition');
        SampleSetlist::move('Come Thou Fount', 3);   // HHH, AG, IIW, CTF: slot 3's next is still IIW...
        SampleSetlist::move('It Is Well', 0);        // IIW, HHH, AG, CTF: slot 3's next is now different
        $this->at(3)->assertSee('Written for It Is Well in C. Check it still fits.')->assertSeeHtml('<span>G7</span>');
    }
}
