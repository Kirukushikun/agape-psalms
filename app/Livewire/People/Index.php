<?php

namespace App\Livewire\People;

use App\Enums\InviteStatus;
use App\Enums\Role;
use App\Models\Activity;
use App\Models\Invite;
use App\Models\User;
use App\Services\Invites;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * People (Admin only, see docs/PLAN.md "Signing in"): add team members by name and send each an
 * invite link, change roles, reset a forgotten PIN. Every action re-checks the policy, because
 * Livewire actions can be called directly.
 */
#[Layout('components.layouts.app', ['title' => 'People', 'tabs' => false])]
class Index extends Component
{
    public string $name = '';

    public string $role = 'member';

    /** The link just made, shown in the sheet so it can be copied. The plain token is never stored. */
    public ?string $link = null;

    /** Set when the link came from a PIN reset rather than a new invite. */
    public ?string $resetFor = null;

    public function mount(): void
    {
        Gate::authorize('manage-people');
    }

    /** @return string|null the link, which the page copies straight away */
    public function invite(Invites $invites): ?string
    {
        Gate::authorize('manage-people');

        $this->validate([
            'name' => ['required', 'string', 'max:40'],
            'role' => ['required', Rule::enum(Role::class)],
        ], ['name.required' => 'Type their name.']);

        $name = trim($this->name);
        if (User::whereRaw('lower(name) = ?', [mb_strtolower($name)])->exists()) {
            $this->addError('name', "{$name} is already on the list.");

            return null;
        }

        $made = $invites->invite($name, Role::from($this->role), auth()->user());
        $this->link = route('invite', $made['token']);
        $this->resetFor = null;
        $this->reset('name', 'role');

        return $this->link;
    }

    public function done(): void
    {
        $this->link = null;
        $this->resetFor = null;
        $this->dispatch('close-sheet');
    }

    public function setRole(int $id): void
    {
        Gate::authorize('manage-people');

        $user = User::findOrFail($id);
        $next = $user->role->next();

        // Never leave the team without an Admin.
        if ($user->role === Role::Admin && User::where('role', Role::Admin)->where('active', true)->count() <= 1) {
            $this->dispatch('toast', message: 'There must be at least one Admin.');

            return;
        }

        $user->update(['role' => $next]);
        Activity::record('role.changed', $user, ['to' => $next->value]);
    }

    /** @return string|null the new link, which the page copies straight away */
    public function resetPin(int $id, Invites $invites): ?string
    {
        Gate::authorize('manage-people');

        // your own PIN: it would sign you out with no PIN to come back in with
        if ($id === auth()->id()) {
            $this->dispatch('toast', message: "You can't reset your own PIN here. Ask another Admin.");

            return null;
        }

        $user = User::findOrFail($id);
        $made = $invites->resetPin($user, auth()->user());
        $this->link = route('invite', $made['token']);
        $this->resetFor = $user->name;
        $this->dispatch('open-sheet', name: 'invite');

        return $this->link;
    }

    /** A new link for someone still waiting (the first one was lost). @return string|null */
    public function newLink(int $id, Invites $invites): ?string
    {
        Gate::authorize('manage-people');

        $invite = Invite::with('user')->where('status', InviteStatus::Pending)->findOrFail($id);
        $made = $invites->reissue($invite, auth()->user());
        $this->link = route('invite', $made['token']);
        $this->resetFor = $invite->is_reset ? $invite->user->name : null;
        $this->dispatch('open-sheet', name: 'invite');

        return $this->link;
    }

    public function cancelInvite(int $id, Invites $invites): void
    {
        Gate::authorize('manage-people');

        $invites->revoke(Invite::findOrFail($id), auth()->user());
    }

    public function render()
    {
        $pending = Invite::with('user')
            ->where('status', InviteStatus::Pending)->where('expires_at', '>', now())
            ->latest()->get();

        return view('livewire.people.index', [
            'people' => User::where('active', true)->whereNotNull('pin_hash')->orderBy('name')->get(),
            'pending' => $pending,
            'roles' => Role::cases(),
            'meId' => auth()->id(),
        ]);
    }
}
