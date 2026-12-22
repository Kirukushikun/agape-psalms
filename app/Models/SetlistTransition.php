<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['setlist_song_id', 'from_chord', 'into_section', 'style', 'custom_chords', 'written_for_song_id', 'written_for_key'])]
class SetlistTransition extends Model
{
    public function writtenFor(): BelongsTo
    {
        return $this->belongsTo(Song::class, 'written_for_song_id');
    }
}
