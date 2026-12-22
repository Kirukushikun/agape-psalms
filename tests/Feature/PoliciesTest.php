<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

class PoliciesTest extends TestCase
{
    public function test_roles_get_exactly_their_abilities(): void
    {
        $admin = User::factory()->role(Role::Admin)->create();
        $editor = User::factory()->role(Role::Editor)->create();
        $member = User::factory()->role(Role::Member)->create();

        $this->assertTrue(Gate::forUser($admin)->allows('manage-people'));
        $this->assertTrue(Gate::forUser($admin)->allows('edit-songs'));
        $this->assertFalse(Gate::forUser($editor)->allows('manage-people'));
        $this->assertTrue(Gate::forUser($editor)->allows('edit-songs'));
        $this->assertFalse(Gate::forUser($member)->allows('manage-people'));
        $this->assertFalse(Gate::forUser($member)->allows('edit-songs'));
    }

    public function test_a_deactivated_admin_has_no_powers(): void
    {
        $gone = User::factory()->role(Role::Admin)->create(['active' => false]);

        $this->assertFalse(Gate::forUser($gone)->allows('manage-people'));
    }
}
