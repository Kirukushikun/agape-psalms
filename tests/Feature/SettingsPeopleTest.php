<?php

namespace Tests\Feature;

use App\Enums\InviteStatus;
use App\Enums\Role;
use App\Livewire\People\Index as People;
use App\Livewire\Settings\Index as Settings;
use App\Models\Invite;
use App\Models\User;
use Livewire\Livewire;
use Tests\TestCase;

class SettingsPeopleTest extends TestCase
{
    private User $me;

    protected function setUp(): void
    {
        parent::setUp();
        $this->me = $this->signIn();
    }

    public function test_settings_shows_who_you_are_and_signs_out(): void
    {
        $this->get('/settings')->assertOk()->assertSee('Tester')->assertSee('Text size')->assertSee('People')->assertSee('Sign out of this phone');
        Livewire::test(Settings::class)->call('signOut')->assertRedirect(route('sign-in'));
        $this->assertGuest();
        $this->get('/')->assertRedirect('/welcome');
    }

    public function test_members_do_not_see_the_people_link(): void
    {
        $this->signIn(Role::Member);
        $this->get('/settings')->assertOk()->assertDontSee('Invite, roles and PIN resets');
    }

    public function test_settings_defaults_are_bounded(): void
    {
        Livewire::test(Settings::class)->call('setTextSize', 'L')->assertSet('textSize', 'L')->call('setTextSize', 'XXL')->assertSet('textSize', 'L')
            ->call('capoDown')->assertSet('capo', 0)->call('capoUp')->assertSet('capo', 1);
    }

    public function test_people_lists_the_team_with_roles(): void
    {
        User::factory()->role(Role::Editor)->create(['name' => 'Ana', 'instrument' => 'Vocals']);

        $this->get('/people')->assertOk()->assertSee('Team')->assertSee('Ana')->assertSee('Vocals')->assertSee('Editor')->assertSee('Tester (you)');
    }

    public function test_inviting_someone_makes_a_link_that_works_and_lists_them(): void
    {
        $c = Livewire::test(People::class)->set('name', 'Ruth')->set('role', 'editor')->call('invite');

        $link = $c->get('link');
        $this->assertStringContainsString('/invite/', $link);
        $c->assertSee('Invite ready');

        $ruth = User::where('name', 'Ruth')->first();
        $this->assertSame(Role::Editor, $ruth->role);
        $this->assertNull($ruth->pin_hash);
        $this->assertSame($this->me->id, $ruth->invites()->first()->created_by);
        $c->call('done')->assertSet('link', null)->assertSee('Invited')->assertSee('Ruth');

        // and the link really opens an invite for Ruth
        auth()->logout();
        $this->get($link)->assertOk()->assertSee('Hi Ruth');
    }

    public function test_a_name_is_required_and_cannot_repeat(): void
    {
        User::factory()->create(['name' => 'Ana']);

        Livewire::test(People::class)->set('name', '')->call('invite')->assertHasErrors(['name' => 'required'])
            ->set('name', 'ana')->call('invite')->assertHasErrors('name')->assertSee('already on the list')
            ->set('name', 'Zed')->set('role', 'god')->call('invite')->assertHasErrors('role');
        $this->assertSame(0, Invite::count());
    }

    public function test_roles_cycle_but_the_last_admin_stays(): void
    {
        $ana = User::factory()->role(Role::Member)->create(['name' => 'Ana']);
        $c = Livewire::test(People::class)->call('setRole', $ana->id);
        $this->assertSame(Role::Admin, $ana->fresh()->role);   // member → admin

        $c->call('setRole', $ana->id);
        $this->assertSame(Role::Leader, $ana->fresh()->role);  // admin → leader: another admin (me) remains
        $c->call('setRole', $ana->id);
        $this->assertSame(Role::Editor, $ana->fresh()->role);  // leader → editor

        $c->call('setRole', $this->me->id);                    // I am now the only admin
        $this->assertSame(Role::Admin, $this->me->fresh()->role);
    }

    public function test_resetting_a_pin_clears_it_and_shows_a_new_link(): void
    {
        $ana = User::factory()->create(['name' => 'Ana']);

        $c = Livewire::test(People::class)->call('resetPin', $ana->id)->assertSee('New PIN for Ana')->assertDispatched('open-sheet');
        $this->assertNull($ana->fresh()->pin_hash);
        $this->assertStringContainsString('/invite/', $c->get('link'));
        $this->assertDatabaseHas('activity', ['action' => 'pin.reset', 'subject_id' => $ana->id]);
    }

    public function test_an_invite_can_be_cancelled_and_the_unused_person_goes_with_it(): void
    {
        $c = Livewire::test(People::class)->set('name', 'Zed')->call('invite');
        $invite = Invite::first();

        $c->call('cancelInvite', $invite->id)->assertDontSee('Zed');
        $this->assertNull(User::where('name', 'Zed')->first());   // never had a PIN, so they go, and their invite with them
        $this->assertDatabaseHas('activity', ['action' => 'invite.revoked']);

        // someone resetting a PIN stays on the team when the reset is cancelled
        $ana = User::factory()->create(['name' => 'Ana']);
        $c->call('resetPin', $ana->id);
        $c->call('cancelInvite', Invite::where('user_id', $ana->id)->first()->id);
        $this->assertNotNull(User::where('name', 'Ana')->first());
        $this->assertSame(InviteStatus::Revoked, Invite::where('user_id', $ana->id)->first()->status);
    }

    public function test_only_admins_reach_people_and_every_action_re_checks(): void
    {
        $ana = User::factory()->create(['name' => 'Ana']);
        $this->signIn(Role::Editor);
        $this->get('/people')->assertForbidden();

        // Livewire actions can be called directly, so the component refuses too
        Livewire::test(People::class)->assertForbidden();

        $this->signIn(Role::Member);
        $this->get('/people')->assertForbidden();
        $this->assertSame(Role::Member, $ana->fresh()->role);
    }

    public function test_making_a_link_hands_it_to_the_page_to_copy(): void
    {
        $c = Livewire::test(People::class)->set('name', 'Ruth')->call('invite');
        $this->assertSame($c->get('link'), $c->effects['returns'][0] ?? null);
        $c->assertSee('Copied. Paste it in a message to them.');
        $this->assertStringContainsString("copyLink(() => \$wire.invite())", Livewire::test(People::class)->html());
    }

    public function test_you_cannot_reset_your_own_pin(): void
    {
        $c = Livewire::test(People::class)->assertDontSee('Reset '.$this->me->name."'s PIN")
            ->call('resetPin', $this->me->id)->assertDispatched('toast')->assertSet('link', null);
        $this->assertNotNull($this->me->fresh()->pin_hash);
        $this->assertSame(0, $this->me->invites()->count());
    }

    public function test_a_lost_invite_link_can_be_replaced(): void
    {
        $c = Livewire::test(People::class)->set('name', 'Ruth')->call('invite');
        $old = $c->get('link');
        $c->call('done');
        $inv = User::where('name', 'Ruth')->first()->invites()->first();

        $c->call('newLink', $inv->id)->assertDispatched('open-sheet');
        $new = $c->get('link');
        $this->assertNotSame($old, $new);
        $this->assertSame(InviteStatus::Revoked, $inv->fresh()->status);

        auth()->logout();
        $this->get($old)->assertDontSee('Hi Ruth');
        $this->get($new)->assertOk()->assertSee('Hi Ruth');
    }

    public function test_the_server_can_make_a_link_for_someone_locked_out(): void
    {
        $this->artisan('people:link', ['name' => 'nobody-here'])->assertFailed();

        // the Admin who reset their own PIN and lost the link: not on the sign-in list any more
        $this->me->forceFill(['pin_hash' => null])->save();
        $this->me->invites()->create(['created_by' => $this->me->id, 'is_reset' => true, 'token_hash' => 'x', 'status' => InviteStatus::Pending, 'expires_at' => now()->addDays(7)]);

        $this->artisan('people:link', ['name' => strtoupper($this->me->name)])->expectsOutputToContain('/invite/')->assertSuccessful();
        $this->assertSame(1, $this->me->invites()->where('status', InviteStatus::Pending)->count());
        $this->assertSame(InviteStatus::Revoked, $this->me->invites()->where('token_hash', 'x')->first()->status);
    }
}
