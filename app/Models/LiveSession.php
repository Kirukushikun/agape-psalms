<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['setlist_id', 'song_id', 'operator_user_id', 'current_section', 'started_at', 'ended_at'])]
class LiveSession extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return ['started_at' => 'datetime', 'ended_at' => 'datetime'];
    }

    /** The one session that is live right now, if any. */
    public static function active(): ?self
    {
        return static::whereNull('ended_at')->latest('id')->first();
    }

    public function scopeLive(Builder $q): Builder
    {
        return $q->whereNull('ended_at');
    }

    public function isLive(): bool
    {
        return $this->ended_at === null;
    }

    public function song(): BelongsTo
    {
        return $this->belongsTo(Song::class);
    }

    public function setlist(): BelongsTo
    {
        return $this->belongsTo(Setlist::class);
    }

    public function operator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'operator_user_id');
    }
}
