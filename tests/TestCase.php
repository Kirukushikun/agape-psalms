<?php

namespace Tests;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    use RefreshDatabase;

    /** Sign in as a new person with the given role (an Admin by default, so every screen opens). */
    protected function signIn(Role $role = Role::Admin): User
    {
        $user = User::factory()->role($role)->create(['name' => 'Tester']);
        $this->actingAs($user);

        return $user;
    }
}
