<?php

namespace App\Models;

use App\Enums\SectionType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['song_id', 'position', 'type'])]
class SongSection extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return ['type' => SectionType::class];
    }

    public function lines(): HasMany
    {
        return $this->hasMany(SongLine::class)->orderBy('position');
    }
}
