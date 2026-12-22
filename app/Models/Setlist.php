<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'service_date', 'created_by'])]
class Setlist extends Model
{
    protected function casts(): array
    {
        return ['service_date' => 'date'];
    }

    public function items(): HasMany
    {
        return $this->hasMany(SetlistSong::class)->orderBy('position');
    }
}
