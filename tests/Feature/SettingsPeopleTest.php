<?php

namespace Tests\Feature;

use App\Livewire\People\Index as People;
use App\Livewire\Settings\Index as Settings;
use Livewire\Livewire;
use Tests\TestCase;

class SettingsPeopleTest extends TestCase
{
    public function test_settings_shows_who_you_are_and_signs_out(): void
    {
        $this->get('/settings')->assertOk()->assertSee('Ana')->assertSee('Text size')->assertSee('People')->assertSee('Sign out of this phone');
        Livewire::test(Settings::class)->call('signOut')->assertRedirect(route('sign-in'));
    }

    public function test_settings_defaults_are_bounded(): void
    {
        Livewire::test(Settings::class)->call('setTextSize', 'L')->assertSet('textSize', 'L')->call('setTextSize', 'XXL')->assertSet('textSize', 'L')
            ->call('capoDown')->assertSet('capo', 0)->call('capoUp')->assertSet('capo', 1);
    }

    public function test_people_lists_the_team_with_roles(): void
    {
        $this->get('/people')->assertOk()->assertSee('Leaders only')->assertSee('Mark')->assertSee('Admin')->assertSee('Editor')->assertSee('Member');
    }

    public function test_inviting_someone_makes_a_single_use_looking_link_and_lists_them(): void
    {
        $c = Livewire::test(People::class)->set('name', 'Daniel')->set('role', 'Editor')->call('invite')->assertHasNoErrors();
        $this->assertMatchesRegularExpression('#/invite/[A-Za-z0-9]{24}$#', $c->get('link'));
        $c->assertSee('Invite ready')->assertSee('Daniel')->assertSee('waiting to make a PIN')->assertCount('pending', 1);
        $c->call('done')->assertSet('link', null)->assertDispatched('close-sheet');
    }

    public function test_a_name_is_required_and_cannot_repeat(): void
    {
        Livewire::test(People::class)->call('invite')->assertHasErrors(['name' => 'required'])->assertSee('Type their name.');
        Livewire::test(People::class)->set('name', 'ana')->call('invite')->assertSee('ana is already on the list.')->assertCount('pending', 0);
        Livewire::test(People::class)->set('name', 'Daniel')->call('invite')->set('name', 'DANIEL')->call('invite')->assertCount('pending', 1);
    }

    public function test_roles_cycle_and_pins_reset(): void
    {
        Livewire::test(People::class)
            ->assertSet('people.1.role', 'Member')->call('cycleRole', 1)->assertSet('people.1.role', 'Admin')
            ->call('cycleRole', 1)->assertSet('people.1.role', 'Editor')->call('cycleRole', 99)
            ->call('resetPin', 1)->assertDispatched('toast');
    }

    public function test_an_invite_can_be_cancelled(): void
    {
        Livewire::test(People::class)->set('name', 'Daniel')->call('invite')->call('cancelInvite', 0)->assertCount('pending', 0);
    }
}
