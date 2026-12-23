<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['slug', 'title', 'artist', 'key', 'tempo_bpm', 'time_signature', 'lyrics', 'arrangement', 'created_by'])]
class Song extends Model
{
    protected function casts(): array
    {
        return ['arrangement' => 'array'];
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

    /** The practice tracks this chart points at. One song can have several (other versions). */
    public function references(): BelongsToMany
    {
        return $this->belongsToMany(SongRequest::class, 'song_request_song')->withTimestamps();
    }
}
