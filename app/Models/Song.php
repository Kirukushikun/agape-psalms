<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['slug', 'title', 'artist', 'key', 'tempo_bpm', 'time_signature', 'lyrics', 'created_by'])]
class Song extends Model
{
    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function sections(): HasMany
    {
        return $this->hasMany(SongSection::class)->orderBy('position');
    }

    public function leaderKeys(): HasMany
    {
        return $this->hasMany(LeaderKey::class);
    }
}
