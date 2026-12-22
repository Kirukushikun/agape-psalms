<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable(['slug', 'title', 'artist', 'key', 'tempo_bpm', 'time_signature', 'lyrics', 'arrangement', 'practice', 'created_by'])]
class Song extends Model
{
    protected function casts(): array
    {
        return ['arrangement' => 'array', 'practice' => 'array'];
    }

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

    public function tracks(): HasMany
    {
        return $this->hasMany(Track::class);
    }

    public function request(): HasOne
    {
        return $this->hasOne(SongRequest::class);
    }
}
