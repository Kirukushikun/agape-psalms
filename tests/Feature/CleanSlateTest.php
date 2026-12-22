<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Setlist;
use App\Models\Song;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** `php artisan db:seed` makes the one Admin and nothing else; the app works with no songs or setlists. */
class CleanSlateTest extends TestCase
{
    public function test_the_seeder_makes_only_the_admin_from_env_and_can_run_again(): void
    {
        config(['app.admin.name' => 'Pastor', 'app.admin.pin' => '0331']);

        $this->seed(DatabaseSeeder::class);
        $this->seed(DatabaseSeeder::class);

        $this->assertSame(1, User::count());
        $admin = User::first();
        $this->assertSame('Pastor', $admin->name);
        $this->assertSame(Role::Admin, $admin->role);
        $this->assertTrue($admin->active);
        $this->assertTrue(Hash::check('0331', $admin->pin_hash));
        $this->assertSame(0, Song::count());
        $this->assertSame(0, Setlist::count());
    }

    public function test_it_refuses_without_a_valid_pin(): void
    {
        foreach (['', '12', 'abcd'] as $pin) {
            config(['app.admin.name' => 'Pastor', 'app.admin.pin' => $pin]);
            $this->seed(DatabaseSeeder::class);
        }
        $this->assertSame(0, User::count());
    }

    public function test_every_screen_opens_with_nothing_in_the_database(): void
    {
        $this->signIn(Role::Admin);
        foreach (['/', '/songs/new', '/setlists', '/tracks', '/tracks/new', '/settings', '/people', '/live', '/live/state'] as $url) {
            $this->get($url)->assertOk();
        }
    }
}
