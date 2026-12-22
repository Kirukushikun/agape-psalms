<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['user_id', 'song_id', 'key', 'capo', 'notes'])]
class UserSongSetting extends Model {}
