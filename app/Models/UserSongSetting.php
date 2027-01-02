<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * One person's own choices for one song. An empty key is the song's key; an empty capo is the
 * person's starting capo (Settings), so changing that moves every song they haven't set themselves.
 */
#[Fillable(['user_id', 'song_id', 'key', 'capo', 'notes'])]
class UserSongSetting extends Model
{
    /** The capo a person plays a song with: their own for it, else their starting capo. */
    public static function capoFor(User $user, ?self $setting): int
    {
        return $setting?->capo ?? (int) $user->default_capo;
    }

    /** What to store for a capo: nothing when it is just the person's starting capo. */
    public static function storeCapo(User $user, int $capo): ?int
    {
        $capo = max(0, min(7, $capo));

        return $capo === (int) $user->default_capo ? null : $capo;
    }
}
