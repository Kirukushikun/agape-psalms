<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['song_section_id', 'position', 'text'])]
class SongLine extends Model
{
    public $timestamps = false;
}
