<?php

namespace App\Models;

use App\Enums\InviteStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['user_id', 'created_by', 'token_hash', 'is_reset', 'status', 'expires_at', 'accepted_at'])]
class Invite extends Model
{
    protected function casts(): array
    {
        return [
            'is_reset' => 'boolean',
            'status' => InviteStatus::class,
            'expires_at' => 'datetime',
            'accepted_at' => 'datetime',
        ];
    }

    public static function hash(string $token): string
    {
        return hash('sha256', $token);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function inviter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** Usable only while pending and not past its expiry. */
    public function isUsable(): bool
    {
        return $this->status === InviteStatus::Pending && $this->expires_at->isFuture();
    }
}
