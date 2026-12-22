<?php

namespace App\Broadcasting;

use App\Models\User;

/** The one channel live mode uses. Anyone active on the team may listen; who is here is shown to the others. */
class LiveChannel
{
    /** @return array{id:int, name:string}|false */
    public function join(User $user): array|false
    {
        return $user->active ? ['id' => $user->id, 'name' => $user->name] : false;
    }
}
