<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable(['slug', 'title', 'artist', 'key', 'tempo_bpm', 'time_signature', 'lyrics', 'arrangement', 'practice', 'created_by', 'listed'])]
class Song extends Model
{
    protected function casts(): array
    {
        return ['arrangement' => 'array', 'practice' => 'array', 'listed' => 'boolean'];
    }

    /** Songs of the Library: not the ones that exist only to hold split tracks. */
    public function scopeListed($query)
    {
        return $query->where('songs.listed', true);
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
