<?php

namespace App\Models;

use App\Enums\RequestStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['title', 'artist', 'practice', 'requested_by', 'source', 'link', 'source_path', 'status', 'claimed_by', 'claimed_at', 'progress', 'failed_reason', 'detected_key', 'tempo_bpm', 'beat_offset', 'chords'])]
class SongRequest extends Model
{
    protected function casts(): array
    {
        return ['status' => RequestStatus::class, 'claimed_at' => 'datetime', 'practice' => 'array', 'chords' => 'array'];
    }

    public function tracks(): HasMany
    {
        return $this->hasMany(Track::class);
    }

    /** The charts this track is given to. Only references: either side can be deleted without the other. */
    public function songs(): BelongsToMany
    {
        return $this->belongsToMany(Song::class, 'song_request_song')->withTimestamps()->orderBy('title');
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function claimer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'claimed_by');
    }
}
