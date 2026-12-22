<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable(['setlist_id', 'song_id', 'position', 'key_override', 'leader_user_id'])]
class SetlistSong extends Model
{
    public $timestamps = false;

    public function setlist(): BelongsTo
    {
        return $this->belongsTo(Setlist::class);
    }

    public function song(): BelongsTo
    {
        return $this->belongsTo(Song::class);
    }

    public function leader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'leader_user_id');
    }

    public function transition(): HasOne
    {
        return $this->hasOne(SetlistTransition::class);
    }

    /** The key it is played in here. */
    public function key(): string
    {
        return $this->key_override ?? $this->song->key;
    }
}
