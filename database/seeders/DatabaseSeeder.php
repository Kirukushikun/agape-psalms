<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * A clean slate: the one Admin and nothing else. Everyone else is invited from the People screen.
 * Name and PIN come from .env (ADMIN_NAME, ADMIN_PIN), so no PIN lives in the code. Safe to run again:
 * it updates that Admin rather than adding another. For sample data use DemoSeeder.
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $name = trim((string) config('app.admin.name'));
        $pin = (string) config('app.admin.pin');

        if ($name === '' || ! preg_match('/^\d{4,6}$/', $pin)) {
            $this->command?->error('Set ADMIN_NAME and ADMIN_PIN (4 to 6 digits) in .env, then run the seeder again.');

            return;
        }

        User::updateOrCreate(['name' => $name], [
            'role' => Role::Admin,
            'pin_hash' => Hash::make($pin),
            'active' => true,
        ]);
    }
}
