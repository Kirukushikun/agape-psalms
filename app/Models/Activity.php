<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/** The access log: who did what. Append-only. */
#[Fillable(['user_id', 'action', 'subject_type', 'subject_id', 'payload', 'ip'])]
class Activity extends Model
{
    protected $table = 'activity';

    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return ['payload' => 'array'];
    }

    public static function record(string $action, ?Model $subject = null, array $payload = [], ?int $userId = null): self
    {
        return static::create([
            'user_id' => $userId ?? auth()->id(),
            'action' => $action,
            'subject_type' => $subject?->getMorphClass(),
            'subject_id' => $subject?->getKey(),
            'payload' => $payload ?: null,
            'ip' => request()->ip(),
        ]);
    }
}
