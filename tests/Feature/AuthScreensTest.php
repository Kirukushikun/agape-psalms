<?php

namespace Tests\Feature;

use App\Enums\InviteStatus;
use App\Enums\Role;
use App\Livewire\Auth\AcceptInvite;
use App\Livewire\Auth\SignIn;
use App\Models\Activity;
use App\Models\Invite;
use App\Models\User;
use App\Services\Invites;
use App\Services\PinSignIn;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;
use Tests\TestCase;

class AuthScreensTest extends TestCase
{
    private function person(string $name = 'Grace', array $with = []): User
    {
        return User::factory()->create(['name' => $name, 'instrument' => 'Keys'] + $with);
    }

    public function test_guests_see_the_home_page_or_sign_in_and_signed_in_people_the_library(): void
    {
        $this->get('/')->assertRedirect('/welcome');
        $this->get('/people')->assertRedirect('/sign-in');

        $this->signIn();
        $this->get('/sign-in')->assertRedirect('/');
    }

    public function test_sign_in_lists_only_active_people_who_have_a_pin(): void
    {
        $this->person('Grace');
        $this->person('Ghost', ['active' => false]);
        $this->person('Newbie', ['pin_hash' => null]);

        $this->get('/sign-in')->assertOk()->assertSee("Who's here?", false)->assertSee('Grace')->assertSee('Keys')
            ->assertDontSee('Ghost')->assertDontSee('Newbie');
    }

    public function test_choosing_a_name_then_back(): void
    {
        $grace = $this->person();

        Livewire::test(SignIn::class)
            ->call('select', $grace->id)->assertSet('who', $grace->id)->assertSee('Hi Grace')
            ->call('back')->assertSet('who', null);
    }

    public function test_unknown_or_hidden_people_are_a_404(): void
    {
        $newbie = $this->person('Newbie', ['pin_hash' => null]);

        Livewire::test(SignIn::class)->call('select', 999)->assertNotFound();
        Livewire::test(SignIn::class)->call('select', $newbie->id)->assertNotFound();
    }

    public function test_right_pin_signs_in_and_is_remembered(): void
    {
        $grace = $this->person();

        Livewire::test(SignIn::class)->call('select', $grace->id)
            ->call('attempt', '1234')->assertReturned(['status' => 'ok', 'left' => 5, 'wait' => 0])
            ->call('enter')->assertRedirect(route('library'));

        $this->assertAuthenticatedAs($grace);
        $this->assertDatabaseHas('activity', ['action' => 'sign-in', 'user_id' => $grace->id]);
    }

    public function test_wrong_pins_count_down_then_lock_even_for_the_right_pin(): void
    {
        $grace = $this->person();
        $c = Livewire::test(SignIn::class)->call('select', $grace->id);

        foreach ([4, 3, 2, 1] as $left) {
            $c->call('attempt', '0000')->assertReturned(['status' => 'bad', 'left' => $left, 'wait' => 0]);
        }
        $c->call('attempt', '0000');   // fifth wrong try locks
        $r = Livewire::test(SignIn::class)->call('select', $grace->id)->call('attempt', '1234'); // fresh component: the lock is on the person
        $this->assertGuest();
        $r->assertReturned(fn ($v) => $v['status'] === 'locked' && $v['wait'] > 0);
        $this->assertSame(5, Activity::where('action', 'sign-in.failed')->count());
    }

    public function test_the_lock_is_per_person(): void
    {
        $a = $this->person('Anna');
        $b = $this->person('Bea');
        for ($i = 0; $i < 5; $i++) {
            app(PinSignIn::class)->attempt($a, '0000');
        }

        $this->assertSame('locked', app(PinSignIn::class)->attempt($a, '1234')['status']);
        $this->assertSame('ok', app(PinSignIn::class)->attempt($b, '1234')['status']);
    }

    public function test_the_lock_lifts_after_the_wait_but_an_hourly_cap_remains(): void
    {
        $a = $this->person('Anna');
        for ($i = 0; $i < 5; $i++) {
            app(PinSignIn::class)->attempt($a, '0000');
        }
        RateLimiter::clear("pin:short:{$a->id}");
        $this->assertSame('bad', app(PinSignIn::class)->attempt($a, '0000')['status']);

        // a patient guesser: clear the short lock again and again and the hourly cap still stops them
        for ($i = 0; $i < 20; $i++) {
            RateLimiter::clear("pin:short:{$a->id}");
            app(PinSignIn::class)->attempt($a, '0000');
        }
        RateLimiter::clear("pin:short:{$a->id}");
        $this->assertSame('locked', app(PinSignIn::class)->attempt($a, '1234')['status']);
    }

    public function test_no_pin_is_accepted_before_choosing_a_name(): void
    {
        Livewire::test(SignIn::class)->call('attempt', '1234')->assertReturned(['status' => 'locked', 'left' => 0, 'wait' => 0]);
        $this->assertGuest();
    }

    public function test_a_person_without_a_pin_or_who_is_inactive_cannot_sign_in(): void
    {
        $this->assertSame('bad', app(PinSignIn::class)->attempt($this->person('A', ['pin_hash' => null]), '1234')['status']);
        $this->assertSame('bad', app(PinSignIn::class)->attempt($this->person('B', ['active' => false]), '1234')['status']);
        $this->assertGuest();
    }

    public function test_invite_make_confirm_done_signs_the_person_in(): void
    {
        $mark = User::factory()->role(Role::Admin)->create(['name' => 'Mark']);
        $made = app(Invites::class)->invite('Ana', Role::Editor, $mark);

        $this->get("/invite/{$made['token']}")->assertOk()->assertSee('Mark invited you')->assertSee('Hi Ana, make a PIN')->assertSee('Editor');

        Livewire::test(AcceptInvite::class, ['token' => $made['token']])
            ->call('next', '123')->assertReturned('waiting')->assertSet('step', 'make')
            ->call('next', '2468')->assertReturned('confirm')->assertSet('step', 'confirm')->assertSee('Type it again')
            ->call('next', '2468')->assertReturned('done')->assertSet('step', 'done')->assertSee("You're in, Ana", false)
            ->call('open')->assertRedirect(route('library'));

        $ana = $made['user']->fresh();
        $this->assertTrue(Hash::check('2468', $ana->pin_hash));
        $this->assertAuthenticatedAs($ana);
        $this->assertSame(InviteStatus::Accepted, $made['invite']->fresh()->status);
    }

    public function test_invite_mismatch_starts_over_and_stores_nothing(): void
    {
        $made = app(Invites::class)->invite('Ana', Role::Member, User::factory()->role(Role::Admin)->create());

        Livewire::test(AcceptInvite::class, ['token' => $made['token']])
            ->call('next', '2468')
            ->call('next', '1357')->assertReturned('mismatch')->assertSet('step', 'make')->assertSet('first', '');

        $this->assertNull($made['user']->fresh()->pin_hash);
        $this->assertSame(InviteStatus::Pending, $made['invite']->fresh()->status);
    }

    public function test_an_invite_link_works_once(): void
    {
        $made = app(Invites::class)->invite('Ana', Role::Member, User::factory()->role(Role::Admin)->create());
        app(Invites::class)->accept($made['token'], '2468');

        $this->assertNull(app(Invites::class)->accept($made['token'], '1111'));
        $this->get("/invite/{$made['token']}")->assertOk()->assertSee("This link doesn't work", false);
        $this->assertTrue(Hash::check('2468', $made['user']->fresh()->pin_hash));
    }

    public function test_an_expired_invite_does_not_work_and_is_marked(): void
    {
        $made = app(Invites::class)->invite('Ana', Role::Member, User::factory()->role(Role::Admin)->create());
        $made['invite']->update(['expires_at' => now()->subMinute()]);

        $this->assertNull(app(Invites::class)->find($made['token']));
        $this->assertSame(InviteStatus::Expired, $made['invite']->fresh()->status);
        Livewire::test(AcceptInvite::class, ['token' => $made['token']])->call('next', '2468')->assertReturned('expired');
        $this->assertNull($made['user']->fresh()->pin_hash);
    }

    public function test_an_unknown_token_is_just_a_dead_link(): void
    {
        $this->get('/invite/nope')->assertOk()->assertSee("This link doesn't work", false);
    }

    public function test_only_the_hash_of_the_token_is_stored(): void
    {
        $made = app(Invites::class)->invite('Ana', Role::Member, User::factory()->role(Role::Admin)->create());

        $this->assertNotSame($made['token'], $made['invite']->token_hash);
        $this->assertSame(Invite::hash($made['token']), $made['invite']->token_hash);
    }

    public function test_a_leader_resetting_a_pin_stops_the_old_one_and_sends_them_back_to_pending(): void
    {
        $admin = User::factory()->role(Role::Admin)->create();
        $grace = $this->person();
        $first = app(Invites::class)->resetPin($grace, $admin);

        $this->assertNull($grace->fresh()->pin_hash);
        $this->assertSame('bad', app(PinSignIn::class)->attempt($grace->fresh(), '1234')['status']);

        // a second reset revokes the first link
        $second = app(Invites::class)->resetPin($grace, $admin);
        $this->assertNull(app(Invites::class)->find($first['token']));
        $this->assertNotNull(app(Invites::class)->find($second['token']));

        app(Invites::class)->accept($second['token'], '9876');
        $this->assertTrue(Hash::check('9876', $grace->fresh()->pin_hash));
    }
}
