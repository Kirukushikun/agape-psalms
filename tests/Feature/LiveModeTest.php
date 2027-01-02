<?php

namespace Tests\Feature;

use App\Broadcasting\LiveChannel;
use App\Events\LiveEnded;
use App\Events\LiveOperatorChanged;
use App\Events\LiveSectionChanged;
use App\Events\LiveSongChanged;
use App\Events\LiveStarted;
use App\Livewire\Live\Follower;
use App\Livewire\Live\Operator;
use App\Livewire\Songs\Show;
use App\Models\LiveSession;
use App\Models\Setlist;
use App\Models\Song;
use App\Models\User;
use App\Models\UserSongSetting;
use App\Services\Live;
use App\Services\Setlists;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Broadcasting\PresenceChannel;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;
use Tests\TestCase;

class LiveModeTest extends TestCase
{
    private Live $live;

    private User $mark;      // Admin

    private User $ana;       // Editor

    private User $ben;       // Member

    private Song $grace;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\DemoSeeder::class);
        $this->live = app(Live::class);
        $this->mark = User::firstWhere('name', 'Mark');
        $this->ana = User::firstWhere('name', 'Ana');
        $this->ben = User::firstWhere('name', 'Ben');
        $this->grace = Song::firstWhere('slug', 'amazing-grace');   // Verse 1, Verse 2, Verse 3
    }

    private function start(?User $by = null, ?Song $song = null, ?Setlist $setlist = null): LiveSession
    {
        return $this->live->start($by ?? $this->mark, $song ?? $this->grace, $setlist)[0];
    }

    // ---- the state table: Idle -> Live -> Ended ----------------------------------------------

    public function test_starting_makes_a_live_session_and_tells_the_team(): void
    {
        Event::fake([LiveStarted::class]);

        [$s, $started] = $this->live->start($this->mark, $this->grace);

        $this->assertTrue($started);
        $this->assertTrue($s->isLive());
        $this->assertSame($this->mark->id, $s->operator_user_id);
        $this->assertSame($s->id, $this->live->active()->id);
        Event::assertDispatched(LiveStarted::class);
        $this->assertDatabaseHas('activity', ['action' => 'live.started']);
    }

    public function test_only_one_session_is_live_and_a_second_person_just_gets_it_back(): void
    {
        $first = $this->start();

        [$again, $started] = $this->live->start($this->ana, Song::firstWhere('slug', 'oceans'));

        $this->assertFalse($started);
        $this->assertSame($first->id, $again->id);
        $this->assertSame($this->mark->id, $again->fresh()->operator_user_id);
        $this->assertSame($this->grace->id, $again->fresh()->song_id);   // her tap did not change the song
        $this->assertSame(1, LiveSession::count());
    }

    public function test_the_operator_starting_another_song_switches_the_session_to_it(): void
    {
        $s = $this->start();
        $this->live->section($s, $this->mark, 2);
        Event::fake([LiveSongChanged::class]);

        $oceans = Song::firstWhere('slug', 'oceans');
        $this->live->start($this->mark, $oceans);

        $this->assertSame($oceans->id, $s->fresh()->song_id);
        $this->assertSame(0, $s->fresh()->current_section);
        Event::assertDispatched(LiveSongChanged::class);
        $this->assertSame(1, LiveSession::count());
    }

    public function test_the_operator_ends_it_and_so_can_an_admin_but_not_an_editor(): void
    {
        Event::fake([LiveEnded::class]);
        $s = $this->start($this->ana);

        $this->expectException(AuthorizationException::class);
        try {
            $this->live->end($s, $this->ben);
        } finally {
            $this->assertTrue($s->fresh()->isLive());
        }
    }

    public function test_an_admin_can_end_live_when_the_operators_phone_has_gone(): void
    {
        Event::fake([LiveEnded::class]);
        $s = $this->start($this->ana);

        $this->live->end($s, $this->mark);

        $this->assertFalse($s->fresh()->isLive());
        $this->assertNull($this->live->active());
        Event::assertDispatched(LiveEnded::class);
        // and then anyone may start again
        $this->assertTrue($this->live->start($this->ben->fresh(), $this->grace)[1]);
    }

    public function test_an_admin_can_end_someone_elses_live_from_the_follower_screen(): void
    {
        Event::fake([LiveEnded::class]);
        $s = $this->start($this->ana);

        $this->actingAs($this->mark);
        $this->get('/live/follower')->assertOk()->assertSee('wire:click="endForEveryone"', false)->assertSee('Ana started it');
        Livewire::test(Follower::class, ['session' => $s->id])->call('endForEveryone')->assertRedirect(route('library'));

        $this->assertFalse($s->fresh()->isLive());
        Event::assertDispatched(LiveEnded::class);
    }

    public function test_only_an_admin_sees_or_can_use_end_on_the_follower_screen(): void
    {
        $s = $this->start($this->mark);

        foreach ([$this->ana, $this->ben] as $who) {
            $this->actingAs($who);
            $this->get('/live/follower')->assertOk()->assertDontSee('endForEveryone');
            try {
                Livewire::test(Follower::class, ['session' => $s->id])->call('endForEveryone');
            } catch (AuthorizationException) {
            }
            $this->assertTrue($s->fresh()->isLive());
        }
    }

    public function test_a_session_forgotten_for_12_hours_ends_by_itself(): void
    {
        $s = $this->start($this->ana);
        $this->travel(11)->hours();
        $this->assertNotNull($this->live->active());

        $this->travel(2)->hours();
        $this->assertNull($this->live->active());
        $this->assertFalse($s->fresh()->isLive());
        $this->assertTrue($this->live->start($this->ben->fresh(), $this->grace)[1]);   // anyone may start again
    }

    public function test_nothing_can_be_done_to_an_ended_session(): void
    {
        $s = $this->start();
        $this->live->end($s, $this->mark);

        $this->expectException(AuthorizationException::class);
        $this->live->section($s, $this->mark, 1);
    }

    // ---- who may broadcast --------------------------------------------------------------------

    public function test_only_the_operator_can_move_the_band_and_every_move_is_broadcast(): void
    {
        $s = $this->start();
        Event::fake([LiveSectionChanged::class]);

        $this->assertSame(2, $this->live->section($s, $this->mark, 2));
        $this->assertSame(2, $s->fresh()->current_section);
        Event::assertDispatchedTimes(LiveSectionChanged::class, 1);

        $this->live->section($s, $this->mark, 2);   // same place: nothing to say
        Event::assertDispatchedTimes(LiveSectionChanged::class, 1);

        try {
            $this->live->section($s, $this->ana, 0);
            $this->fail('a follower moved the band');
        } catch (AuthorizationException) {
        }
        $this->assertSame(2, $s->fresh()->current_section);
    }

    public function test_the_place_is_kept_inside_the_song(): void
    {
        $s = $this->start();

        $this->assertSame(2, $this->live->section($s, $this->mark, 99));   // 3 sections
        $this->assertSame(0, $this->live->section($s, $this->mark, -5));
    }

    public function test_handing_over_moves_the_role_and_the_old_operator_is_locked_out(): void
    {
        $s = $this->start();
        Event::fake([LiveOperatorChanged::class]);

        $this->live->handOver($s, $this->mark, $this->ben);

        $this->assertSame($this->ben->id, $s->fresh()->operator_user_id);
        Event::assertDispatched(LiveOperatorChanged::class);
        $this->assertSame(1, $this->live->section($s, $this->ben, 1));

        // Mark's phone still shows the buttons, but the server no longer listens
        $this->expectException(AuthorizationException::class);
        $this->live->section($s, $this->mark, 0);
    }

    public function test_cannot_hand_over_to_yourself_or_to_someone_who_is_inactive(): void
    {
        $s = $this->start();
        $gone = User::factory()->create(['active' => false]);

        $this->live->handOver($s, $this->mark, $this->mark);
        $this->live->handOver($s, $this->mark, $gone);

        $this->assertSame($this->mark->id, $s->fresh()->operator_user_id);
    }

    public function test_a_follower_cannot_hand_over(): void
    {
        $s = $this->start();

        $this->expectException(AuthorizationException::class);
        $this->live->handOver($s, $this->ana, $this->ana);
    }

    public function test_events_go_on_the_presence_channel_and_carry_no_scroll_position(): void
    {
        $s = $this->start();
        $e = new LiveSectionChanged($s);

        $this->assertEquals([new PresenceChannel('live')], $e->broadcastOn());
        $this->assertSame('section', $e->broadcastAs());
        $this->assertSame(['session' => $s->id, 'index' => 0, 'song' => $this->grace->id, 'operator' => $this->mark->id, 'live' => true], $e->broadcastWith());
    }

    // ---- setlists ----------------------------------------------------------------------------

    public function test_moving_to_the_next_song_of_a_setlist_takes_everyone_along(): void
    {
        $sunday = Setlist::firstWhere('name', 'Sunday service');
        $s = $this->start(song: Song::firstWhere('slug', 'come-thou-fount'), setlist: $sunday);
        $this->live->section($s, $this->mark, 0);
        Event::fake([LiveSongChanged::class]);

        $this->assertTrue($this->live->song($s, $this->mark, 1));

        $this->assertSame(Song::firstWhere('slug', 'holy-holy-holy')->id, $s->fresh()->song_id);
        $this->assertSame(0, $s->fresh()->current_section);
        Event::assertDispatched(LiveSongChanged::class);
        $this->assertFalse($this->live->song($s, $this->mark, 99));   // no such position
        $this->assertFalse($this->live->song($s, $this->mark, 1));    // already there

        $this->expectException(AuthorizationException::class);
        $this->live->song($s, $this->ana, 2);
    }

    public function test_a_song_alone_has_no_next_song(): void
    {
        $s = $this->start();

        $this->assertFalse($this->live->song($s, $this->mark, 1));
    }

    // ---- what is shown -----------------------------------------------------------------------

    public function test_the_sung_order_repeats_sections_and_each_gets_its_own_button(): void
    {
        $this->grace->update(['arrangement' => [0, 1, 0, 2]]);

        $this->assertSame([0, 1, 0, 2], $this->live->order($this->grace));
        $v = $this->live->view($this->start(), $this->mark, band: true);
        $this->assertSame(['V1', 'V2', 'V1', 'V3'], array_column($v['sections'], 'code'));
        $this->assertSame(['Verse 1', 'Verse 2', 'Verse 1', 'Verse 3'], array_column($v['sections'], 'name'));
    }

    public function test_a_bad_or_missing_arrangement_falls_back_to_the_chart_order(): void
    {
        $this->assertSame([0, 1, 2], $this->live->order($this->grace));
        $this->grace->update(['arrangement' => [9, -1, 'x']]);
        $this->assertSame([0, 1, 2], $this->live->order($this->grace->fresh()));
        $this->grace->update(['arrangement' => [2, 7, 1]]);
        $this->assertSame([2, 1], $this->live->order($this->grace->fresh()));   // a section that is gone is skipped
    }

    public function test_following_shows_the_bands_key_and_no_capo_leaving_shows_my_own(): void
    {
        $sunday = Setlist::firstWhere('name', 'Sunday service');
        $item = $sunday->items()->whereHas('song', fn ($q) => $q->where('slug', 'amazing-grace'))->first();
        app(Setlists::class)->setKey($item, 'A');   // the band plays it in A
        UserSongSetting::create(['user_id' => $this->ben->id, 'song_id' => $this->grace->id, 'key' => 'Bb', 'capo' => 3]);
        $s = $this->start(song: $this->grace, setlist: $sunday);

        $band = $this->live->view($s, $this->ben, band: true);
        $mine = $this->live->view($s, $this->ben, band: false);

        $this->assertSame(['A', 0], [$band['key'], $band['capo']]);
        $this->assertSame(['Bb', 3], [$mine['key'], $mine['capo']]);
        $this->assertSame('Sunday service', $band['setlist']);
        $this->assertSame([2, 4], [$band['position'], $band['total']]);
    }

    // ---- the doors --------------------------------------------------------------------------

    public function test_nobody_is_live_means_a_waiting_page_not_an_error(): void
    {
        $this->actingAs($this->mark);

        $this->get('/live')->assertOk()->assertSee('Nobody is live');
        $this->get('/live/operator')->assertRedirect('/live');
        $this->get('/live/follower')->assertRedirect('/live');
        $this->getJson('/live/state')->assertOk()->assertExactJson(['live' => false]);
    }

    public function test_each_person_is_sent_to_their_own_door(): void
    {
        $this->start();

        $this->actingAs($this->mark)->get('/live')->assertRedirect('/live/operator');
        $this->actingAs($this->ben)->get('/live')->assertRedirect('/live/follower');
        $this->actingAs($this->ben)->get('/live/operator')->assertRedirect('/live');       // not the operator
        $this->actingAs($this->mark)->get('/live/follower')->assertRedirect('/live');      // the operator does not follow themselves
    }

    public function test_only_editors_and_admins_may_start_and_a_member_is_refused(): void
    {
        $this->actingAs($this->ben)->post('/live/start', ['song' => 'amazing-grace'])->assertForbidden();
        $this->assertNull($this->live->active());

        $this->actingAs($this->ana)->post('/live/start', ['song' => 'amazing-grace'])->assertRedirect('/live/operator');
        $this->assertSame($this->ana->id, $this->live->active()->operator_user_id);
    }

    public function test_starting_checks_its_input_and_ignores_a_setlist_the_song_is_not_in(): void
    {
        $this->actingAs($this->mark)->post('/live/start', ['song' => 'nope'])->assertSessionHasErrors('song');
        $this->actingAs($this->mark)->post('/live/start', ['song' => 'oceans', 'setlist' => Setlist::firstWhere('name', 'Sunday service')->id])->assertRedirect('/live/operator');
        $this->assertNull($this->live->active()->setlist_id);
    }

    public function test_someone_else_starting_while_live_joins_instead_and_is_told(): void
    {
        $this->start();

        $this->actingAs($this->ana)->post('/live/start', ['song' => 'oceans'])->assertRedirect('/live')->assertSessionHas('toast');
        $this->assertSame($this->mark->id, $this->live->active()->operator_user_id);
    }

    public function test_the_state_endpoint_lets_a_phone_that_slept_catch_up(): void
    {
        $s = $this->start();
        $this->live->section($s, $this->mark, 2);

        $this->actingAs($this->ben)->getJson('/live/state')->assertOk()->assertExactJson([
            'live' => true, 'session' => $s->id, 'index' => 2, 'song' => $this->grace->id, 'operator' => $this->mark->id,
        ]);

        auth()->logout();
        $this->getJson('/live/state')->assertUnauthorized();
    }

    public function test_the_live_pill_shows_everywhere_but_the_live_screens(): void
    {
        $this->actingAs($this->ben)->get('/')->assertSee('id="livePill"', false)->assertDontSee('Live · Amazing Grace');
        $this->start();
        $this->actingAs($this->ben)->get('/')->assertSee('Live · Amazing Grace')->assertSee('href="'.route('live').'"', false);
        $this->get('/live/follower')->assertDontSee('id="livePill"', false);
    }

    // ---- the screens -------------------------------------------------------------------------

    public function test_operator_has_a_button_per_sung_section_with_repeats(): void
    {
        $this->grace->update(['arrangement' => [0, 1, 0, 2]]);
        $s = $this->start();

        $r = $this->actingAs($this->mark)->get('/live/operator')->assertOk()->assertSee('Amazing Grace')->assertSee('LIVE')->assertSee('End');
        $r->assertSeeInOrder(['data-i="0"', '>V1<', 'data-i="1"', '>V2<', 'data-i="2"', '>V1<', 'data-i="3"', '>V3<'], false);
        $this->assertSame(4, substr_count($r->getContent(), 'class="lsec"'));
    }

    public function test_operator_screen_actions_check_the_current_operator(): void
    {
        $s = $this->start();
        $this->actingAs($this->mark);

        Livewire::test(Operator::class, ['session' => $s->id])->call('go', 1)->assertReturned(true);
        $this->assertSame(1, $s->fresh()->current_section);

        $this->live->handOver($s, $this->mark, $this->ana);
        Livewire::test(Operator::class, ['session' => $s->id])->call('go', 2)->assertReturned(false);   // the buttons no longer work
        $this->assertSame(1, $s->fresh()->current_section);
    }

    public function test_hand_over_and_end_from_the_screen(): void
    {
        $s = $this->start();
        $this->actingAs($this->mark);

        Livewire::test(Operator::class, ['session' => $s->id])->call('handOver', $this->ben->id)->assertRedirect(route('live'));
        $this->assertSame($this->ben->id, $s->fresh()->operator_user_id);

        $this->actingAs($this->ben);
        Livewire::test(Operator::class, ['session' => $s->id])->call('end')->assertRedirect(route('library'));
        $this->assertFalse($s->fresh()->isLive());
    }

    public function test_a_follower_screen_has_no_section_buttons_and_leaving_brings_back_key_and_capo(): void
    {
        $s = $this->start();
        $this->actingAs($this->ben);

        $this->get('/live/follower')->assertOk()->assertSee('Following Mark')->assertSee('Leave')->assertDontSee('id="opDock"', false)->assertDontSee('aria-label="Key up"', false);

        Livewire::test(Follower::class, ['session' => $s->id])
            ->assertSet('following', true)->assertDontSee('Capo')
            ->call('keyUp')->call('capoUp')                                          // ignored while following
            ->call('leave')->assertSet('following', false)->assertSee('Rejoin')->assertSee('Capo')->assertSee('Band is on')
            ->call('keyUp')->call('capoUp')->call('capoUp')
            ->assertSeeHtml('<b>Ab</b>')->assertSeeHtml('<b>2</b>')
            ->call('rejoin')->assertSet('following', true)->assertDontSee('Capo');

        $mine = UserSongSetting::where('user_id', $this->ben->id)->first();
        $this->assertSame(['Ab', 2], [$mine->key, $mine->capo]);
    }

    // ---- the channel -------------------------------------------------------------------------

    public function test_anyone_active_may_join_the_channel_and_is_named_to_the_others(): void
    {
        $this->assertSame(['id' => $this->ben->id, 'name' => 'Ben'], (new LiveChannel)->join($this->ben));
        $this->assertFalse((new LiveChannel)->join(User::factory()->create(['active' => false])));
    }

    public function test_the_channel_door_lets_the_team_in_and_keeps_guests_and_the_inactive_out(): void
    {
        config(['broadcasting.default' => 'reverb', 'broadcasting.connections.reverb.key' => 'k', 'broadcasting.connections.reverb.secret' => 's', 'broadcasting.connections.reverb.app_id' => '1']);
        Broadcast::purge();
        require base_path('routes/channels.php');   // the new driver needs the channels registered again
        $join = ['socket_id' => '123.456', 'channel_name' => 'presence-live'];

        $this->postJson('/broadcasting/auth', $join)->assertForbidden();                       // a guest

        $ok = $this->actingAs($this->ben)->postJson('/broadcasting/auth', $join)->assertOk();
        $this->assertArrayHasKey('auth', $ok->json());
        $this->assertSame(['id' => $this->ben->id, 'name' => 'Ben'], json_decode($ok->json('channel_data'), true)['user_info']);

        $this->actingAs(User::factory()->create(['active' => false]))->postJson('/broadcasting/auth', $join)->assertForbidden();
        $this->actingAs($this->ben)->postJson('/broadcasting/auth', ['socket_id' => '123.456', 'channel_name' => 'presence-other'])->assertForbidden();
    }

    // ---- the sung order editor --------------------------------------------------------------

    public function test_an_editor_sets_the_sung_order_and_the_charts_own_order_stores_nothing(): void
    {
        $this->actingAs($this->ana);

        Livewire::test(Show::class, ['song' => $this->grace])
            ->call('openArrangement')->assertSet('arr', [0, 1, 2])
            ->call('arrAdd', 0)->call('arrAdd', 99)->assertSet('arr', [0, 1, 2, 0])
            ->call('arrRemove', 1)->assertSet('arr', [0, 2, 0])
            ->call('arrSave')->assertDispatched('toast');
        $this->assertSame([0, 2, 0], $this->grace->fresh()->arrangement);

        Livewire::test(Show::class, ['song' => $this->grace->fresh()])->call('openArrangement')->set('arr', [0, 1, 2])->call('arrSave');
        $this->assertNull($this->grace->fresh()->arrangement);
    }

    public function test_the_last_entry_cannot_be_removed_and_members_cannot_edit_the_order(): void
    {
        $this->actingAs($this->ana);
        Livewire::test(Show::class, ['song' => $this->grace])->set('arr', [1])->call('arrRemove', 0)->assertSet('arr', [1]);

        $this->actingAs($this->ben);
        Livewire::test(Show::class, ['song' => $this->grace])->call('openArrangement')->assertForbidden();
    }

    public function test_only_people_who_can_lead_see_go_live(): void
    {
        $this->actingAs($this->ana)->get('/songs/amazing-grace')->assertSee('Go live');
        $this->actingAs($this->ben)->get('/songs/amazing-grace')->assertDontSee('Go live');
    }
}
