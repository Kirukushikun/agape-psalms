<?php

namespace App\Models;

use App\Enums\RequestStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['song_id', 'title', 'artist', 'practice', 'requested_by', 'source', 'link', 'source_path', 'status', 'claimed_by', 'claimed_at', 'progress', 'failed_reason', 'detected_key', 'tempo_bpm', 'beat_offset', 'chords'])]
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

    /** The Library song this is about, if there is one. Only a reference: either can be deleted without the other. */
    public function song(): BelongsTo
    {
        return $this->belongsTo(Song::class);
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
