<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\User;
use App\Support\SampleData;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    /** The mockup's team. Everyone gets PIN 1234, so this is for local development only. */
    public function run(): void
    {
        if (app()->isProduction()) {
            $this->command?->error('The demo team has a known PIN. Not seeding in production.');

            return;
        }

        $roles = ['Mark' => Role::Admin, 'Ana' => Role::Editor, 'Grace' => Role::Editor];

        foreach (SampleData::team() as $p) {
            User::updateOrCreate(['name' => $p['name']], [
                'role' => $roles[$p['name']] ?? Role::Member,
                'instrument' => $p['role'],
                'avatar_from' => $p['from'],
                'avatar_to' => $p['to'],
                'pin_hash' => Hash::make('1234'),
                'active' => true,
            ]);
        }

        $this->call(SongSeeder::class);
        $this->call(SetlistSeeder::class);
    }
}
