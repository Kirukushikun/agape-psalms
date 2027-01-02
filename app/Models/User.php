<?php

namespace App\Models;

use App\Enums\Role;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;

#[Fillable(['name', 'role', 'instrument', 'avatar_from', 'avatar_to', 'pin_hash', 'active', 'default_capo'])]
#[Hidden(['password', 'pin_hash', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'role' => Role::class,
            'active' => 'boolean',
            'default_capo' => 'integer',
        ];
    }

    public function invites(): HasMany
    {
        return $this->hasMany(Invite::class);
    }

    public function hasPin(): bool
    {
        return $this->pin_hash !== null;
    }

    public function gradient(): string
    {
        return 'linear-gradient(140deg,'.($this->avatar_from ?? '#52525B').','.($this->avatar_to ?? '#27272A').')';
    }
}
