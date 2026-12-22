<?php

namespace Tests\Feature;

use App\Livewire\Auth\AcceptInvite;
use App\Livewire\Auth\SignIn;
use Livewire\Livewire;
use Tests\TestCase;

class AuthScreensTest extends TestCase
{
    public function test_sign_in_lists_the_team(): void
    {
        $this->get('/sign-in')->assertOk()->assertSee("Who's here?", false)->assertSee('Grace')->assertSee('Drums');
    }

    public function test_choosing_a_name_then_back(): void
    {
        Livewire::test(SignIn::class)
            ->call('select', 3)->assertSet('who', 3)->assertSee('Hi Mark')
            ->call('back')->assertSet('who', null);
    }

    public function test_unknown_person_is_a_404(): void
    {
        Livewire::test(SignIn::class)->call('select', 99)->assertNotFound();
    }

    public function test_right_pin_signs_in_and_enter_goes_to_the_library(): void
    {
        Livewire::test(SignIn::class)->call('select', 0)
            ->call('attempt', '1234')->assertReturned(['status' => 'ok', 'left' => 5])
            ->call('enter')->assertRedirect(route('library'));
    }

    public function test_wrong_pins_count_down_then_lock(): void
    {
        $c = Livewire::test(SignIn::class)->call('select', 0);

        foreach ([4, 3, 2, 1] as $left) {
            $c->call('attempt', '0000')->assertReturned(['status' => 'bad', 'left' => $left]);
        }
        $c->call('attempt', '0000')->assertReturned(['status' => 'locked', 'left' => 0]);
        // locked: even the right PIN is refused until unlocked
        $c->call('attempt', '1234')->assertReturned(['status' => 'locked', 'left' => 0]);
        $c->call('unlock')->call('attempt', '1234')->assertReturned(['status' => 'ok', 'left' => 5]);
    }

    public function test_no_pin_is_accepted_before_choosing_a_name(): void
    {
        Livewire::test(SignIn::class)->call('attempt', '1234')->assertReturned(['status' => 'locked', 'left' => 0]);
    }

    public function test_invite_make_confirm_done(): void
    {
        $this->get('/invite/abc')->assertOk()->assertSee('Mark invited you')->assertSee('make a PIN');

        Livewire::test(AcceptInvite::class, ['token' => 'abc'])
            ->call('next', '123')->assertReturned('waiting')->assertSet('step', 'make')
            ->call('next', '2468')->assertReturned('confirm')->assertSet('step', 'confirm')->assertSee('Type it again')
            ->call('next', '2468')->assertReturned('done')->assertSet('step', 'done')->assertSee("You're in, Ana", false)
            ->call('open')->assertRedirect(route('library'));
    }

    public function test_invite_mismatch_starts_over(): void
    {
        Livewire::test(AcceptInvite::class, ['token' => 'abc'])
            ->call('next', '2468')
            ->call('next', '1357')->assertReturned('mismatch')->assertSet('step', 'make')->assertSet('first', '');
    }
}
