<?php

namespace App\Livewire\Auth;

use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * 00b Invite. Scaffold: any token works and the invite is always "Mark invited Ana as a Member".
 * Make a PIN (4 to 6 digits), type it again, then you're in. Nothing is persisted.
 */
#[Layout('components.layouts.app', ['title' => 'Invite', 'tabs' => false])]
class AcceptInvite extends Component
{
    public string $token = '';

    public string $step = 'make'; // make | confirm | done

    public string $first = '';

    public function mount(string $token): void
    {
        $this->token = $token;
    }

    /** @return string one of: waiting | confirm | mismatch | done */
    public function next(string $pin): string
    {
        if (! preg_match('/^\d{4,6}$/', $pin)) {
            return 'waiting';
        }

        if ($this->step === 'make') {
            $this->first = $pin;
            $this->step = 'confirm';

            return 'confirm';
        }

        if ($this->step === 'confirm' && ! hash_equals($this->first, $pin)) {
            $this->first = '';
            $this->step = 'make';

            return 'mismatch';
        }

        $this->step = 'done';

        return 'done';
    }

    public function open(): void
    {
        $this->redirectRoute('library');
    }

    public function render()
    {
        return view('livewire.auth.accept-invite');
    }
}
