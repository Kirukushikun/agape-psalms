<?php

namespace App\Livewire\Auth;

use App\Services\Invites;
use App\Services\PinSignIn;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * 00b Invite. The link is single use and expires. Make a PIN (4 to 6 digits), type it again,
 * then you're signed in. The PIN is only stored once both entries match.
 */
#[Layout('components.layouts.app', ['title' => 'Invite', 'tabs' => false])]
class AcceptInvite extends Component
{
    public string $token = '';

    public string $step = 'make'; // make | confirm | done

    public string $first = '';

    /** Shown on screen; null when the link is not usable (used, expired, revoked or unknown). */
    public ?string $name = null;

    public ?string $inviter = null;

    public ?string $inviterFrom = null;

    public ?string $inviterTo = null;

    public ?string $role = null;

    public function mount(string $token, Invites $invites): void
    {
        $this->token = $token;
        $invite = $invites->find($token);
        if ($invite) {
            $this->name = $invite->user->name;
            $this->role = $invite->user->role->label();
            $this->inviter = $invite->inviter?->name ?? 'A leader';
            $this->inviterFrom = $invite->inviter?->avatar_from;
            $this->inviterTo = $invite->inviter?->avatar_to;
        }
    }

    /** @return string one of: waiting | confirm | mismatch | done | expired */
    public function next(string $pin, Invites $invites, PinSignIn $signIn): string
    {
        if ($this->name === null) {
            return 'expired';
        }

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

        $user = $invites->accept($this->token, $pin);
        if (! $user) {
            $this->name = null;

            return 'expired';
        }

        $signIn->login($user);
        $this->first = '';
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
