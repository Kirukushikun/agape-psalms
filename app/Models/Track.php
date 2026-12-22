<?php

namespace App\Models;

use App\Enums\Stem;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['song_id', 'stem', 'path', 'size', 'mime'])]
class Track extends Model
{
    protected function casts(): array
    {
        return ['stem' => Stem::class];
    }

    public function song(): BelongsTo
    {
        return $this->belongsTo(Song::class);
    }
}
