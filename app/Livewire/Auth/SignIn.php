<?php

namespace App\Livewire\Auth;

use App\Support\SampleData;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * 00 Sign in. Scaffold: the demo PIN is 1234 and nothing is persisted. The PIN is typed
 * client-side and sent once, when complete, which is also how the real version will work.
 */
#[Layout('components.layouts.app', ['title' => 'Sign in', 'tabs' => false])]
class SignIn extends Component
{
    public const DEMO_PIN = '1234';

    public const MAX_TRIES = 5;

    public ?int $who = null;

    public int $tries = 0;

    public function select(int $index): void
    {
        abort_unless(isset(SampleData::team()[$index]), 404);

        $this->who = $index;
        $this->tries = 0;
    }

    public function back(): void
    {
        $this->who = null;
        $this->tries = 0;
    }

    /** @return array{status:string, left:int} */
    public function attempt(string $pin): array
    {
        if ($this->who === null || $this->tries >= self::MAX_TRIES) {
            return ['status' => 'locked', 'left' => 0];
        }

        if (hash_equals(self::DEMO_PIN, $pin)) {
            $this->tries = 0;

            return ['status' => 'ok', 'left' => self::MAX_TRIES];
        }

        $left = self::MAX_TRIES - ++$this->tries;

        return ['status' => $left > 0 ? 'bad' : 'locked', 'left' => $left];
    }

    public function unlock(): void
    {
        $this->tries = 0;
    }

    public function enter(): void
    {
        $this->redirectRoute('library');
    }

    public function render()
    {
        return view('livewire.auth.sign-in', ['team' => SampleData::team()]);
    }
}
