<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\User;
use App\Support\SampleData;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DemoSeeder extends Seeder
{
    /**
     * The mockup's team, songs and setlists, for local development and the tests. Everyone gets PIN 1234.
     * Run it by hand: php artisan db:seed --class=DemoSeeder
     */
    public function run(): void
    {
        if (app()->isProduction()) {
            $this->command?->error('The demo team has a known PIN. Not seeding in production.');

            return;
        }

        $roles = ['Mark' => Role::Admin, 'Ana' => Role::Editor, 'Grace' => Role::Leader];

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
