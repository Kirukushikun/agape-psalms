<?php

namespace App\Console\Commands;

use App\Enums\InviteStatus;
use App\Models\User;
use App\Services\Invites;
use Illuminate\Console\Command;

/**
 * A sign-in link for one person, made on the server. For when nobody who can manage people can sign in
 * (the only Admin forgot their PIN, or lost the link after a reset). Prints the link; the old one stops working.
 */
class PeopleLink extends Command
{
    protected $signature = 'people:link {name : the person, as their name appears in the app}';

    protected $description = 'Make a new link for someone to choose a PIN and sign in (prints it)';

    public function handle(Invites $invites): int
    {
        $name = trim((string) $this->argument('name'));
        $user = User::whereRaw('lower(name) = ?', [mb_strtolower($name)])->first();
        if (! $user) {
            $this->error("Nobody called {$name}. People: ".User::orderBy('name')->pluck('name')->implode(', '));

            return self::FAILURE;
        }

        $had = $user->hasPin();
        $pending = $user->invites()->where('status', InviteStatus::Pending)->latest('id')->first();
        $made = $pending
            ? $invites->reissue($pending, $user)
            : $invites->resetPin($user, $user);
        if (! $user->active) {
            $user->forceFill(['active' => true])->save();
        }

        $this->line("Link for {$user->name} ({$user->role->label()}), works once, for ".Invites::DAYS.' days:');
        $this->line(route('invite', $made['token']));
        if ($had && ! $pending) {
            $this->line('Their old PIN has stopped working.');
        }

        return self::SUCCESS;
    }
}
