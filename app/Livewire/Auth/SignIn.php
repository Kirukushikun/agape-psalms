<?php

namespace App\Livewire\Auth;

use App\Models\User;
use App\Services\PinSignIn;
use Illuminate\Support\Collection;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * 00 Sign in. Tap your name, type your PIN. The PIN is typed client-side and sent once, when complete.
 * Throttling lives in PinSignIn, keyed by person, so reloading the page does not reset the count.
 */
#[Layout('components.layouts.app', ['title' => 'Sign in', 'tabs' => false])]
class SignIn extends Component
{
    public ?int $who = null;

    /** @return Collection<int, User> People who can sign in: active and with a PIN set. */
    private function team(): Collection
    {
        return User::where('active', true)->whereNotNull('pin_hash')->orderBy('name')->get();
    }

    public function select(int $id): void
    {
        abort_unless($this->team()->contains('id', $id), 404);

        $this->who = $id;
    }

    public function back(): void
    {
        $this->who = null;
    }

    /** @return array{status:string, left:int, wait:int} */
    public function attempt(string $pin, PinSignIn $signIn): array
    {
        $user = $this->who === null ? null : $this->team()->firstWhere('id', $this->who);
        if (! $user) {
            return ['status' => 'locked', 'left' => 0, 'wait' => 0];
        }

        return $signIn->attempt($user, $pin);
    }

    public function enter(): void
    {
        $this->redirectIntended(route('library'));
    }

    public function render()
    {
        $team = $this->team();

        return view('livewire.auth.sign-in', ['team' => $team, 'me' => $team->firstWhere('id', $this->who)]);
    }
}
