<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'service_date', 'created_by', 'leader_user_id'])]
class Setlist extends Model
{
    protected function casts(): array
    {
        return ['service_date' => 'date'];
    }

    /** The worship leader of this service. */
    public function leader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'leader_user_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(SetlistSong::class)->orderBy('position');
    }
}
