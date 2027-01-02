<?php

namespace App\Services;

use App\Enums\InviteStatus;
use App\Enums\Role;
use App\Models\Activity;
use App\Models\Invite;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/** The invite lifecycle. Tokens are single use, expire, and only their hash is stored. */
class Invites
{
    public const DAYS = 7;

    /** Add a person and give them an invite. @return array{user:User, invite:Invite, token:string} */
    public function invite(string $name, Role $role, User $by): array
    {
        return DB::transaction(function () use ($name, $role, $by) {
            $user = User::create(['name' => $name, 'role' => $role, 'active' => true]);
            [$invite, $token] = $this->issue($user, $by);
            Activity::record('invite.created', $user, ['role' => $role->value], $by->id);

            return compact('user', 'invite', 'token');
        });
    }

    /** A leader resets a forgotten PIN: the old PIN stops working and a fresh invite is made. @return array{invite:Invite, token:string} */
    public function resetPin(User $user, User $by): array
    {
        return DB::transaction(function () use ($user, $by) {
            $user->invites()->where('status', InviteStatus::Pending)->update(['status' => InviteStatus::Revoked]);
            $user->forceFill(['pin_hash' => null])->save();
            [$invite, $token] = $this->issue($user, $by, reset: true);
            Activity::record('pin.reset', $user, userId: $by->id);

            return compact('invite', 'token');
        });
    }

    /**
     * A fresh link for someone still waiting to make a PIN, when the first link was lost (only its hash is
     * kept, so it can't be shown again). The old link stops working. @return array{invite:Invite, token:string}
     */
    public function reissue(Invite $invite, User $by): array
    {
        return DB::transaction(function () use ($invite, $by) {
            $invite->update(['status' => InviteStatus::Revoked]);
            [$new, $token] = $this->issue($invite->user, $by, reset: $invite->is_reset);
            Activity::record('invite.reissued', $invite->user, userId: $by->id);

            return ['invite' => $new, 'token' => $token];
        });
    }

    public function revoke(Invite $invite, User $by): void
    {
        if ($invite->status !== InviteStatus::Pending) {
            return;
        }
        $invite->update(['status' => InviteStatus::Revoked]);
        // A person who was only invited and never made a PIN goes with the invite; someone resetting a PIN stays.
        if (! $invite->is_reset && ! $invite->user->hasPin()) {
            $invite->user->delete();
        }
        Activity::record('invite.revoked', null, ['person' => $invite->user->name], $by->id);
    }

    /** The invite for a link, if it can still be used. Marks a stale one Expired. */
    public function find(string $token): ?Invite
    {
        $invite = Invite::with('user', 'inviter')->where('token_hash', Invite::hash($token))->first();
        if (! $invite) {
            return null;
        }
        if ($invite->status === InviteStatus::Pending && $invite->expires_at->isPast()) {
            $invite->update(['status' => InviteStatus::Expired]);
        }

        return $invite->isUsable() ? $invite : null;
    }

    /** Set the PIN and spend the invite. Returns false if the link is no longer good. */
    public function accept(string $token, string $pin): ?User
    {
        if (! preg_match('/^\d{4,6}$/', $pin)) {
            return null;
        }

        return DB::transaction(function () use ($token, $pin) {
            $invite = Invite::where('token_hash', Invite::hash($token))->lockForUpdate()->first();
            if (! $invite || ! $invite->isUsable()) {
                return null;
            }
            $invite->user->forceFill(['pin_hash' => Hash::make($pin), 'active' => true])->save();
            $invite->update(['status' => InviteStatus::Accepted, 'accepted_at' => now()]);
            Activity::record('invite.accepted', $invite->user, userId: $invite->user->id);

            return $invite->user;
        });
    }

    /** @return array{0:Invite, 1:string} */
    private function issue(User $user, User $by, bool $reset = false): array
    {
        $token = Str::random(32);
        $invite = $user->invites()->create([
            'created_by' => $by->id,
            'is_reset' => $reset,
            'token_hash' => Invite::hash($token),
            'status' => InviteStatus::Pending,
            'expires_at' => now()->addDays(self::DAYS),
        ]);

        return [$invite, $token];
    }
}
