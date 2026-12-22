<?php

namespace App\Models;

use App\Enums\RequestStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['song_id', 'requested_by', 'source', 'link', 'source_path', 'status', 'claimed_by', 'claimed_at', 'progress', 'failed_reason'])]
class SongRequest extends Model
{
    protected function casts(): array
    {
        return ['status' => RequestStatus::class, 'claimed_at' => 'datetime'];
    }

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
