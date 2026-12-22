<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Members can't edit songs or setlists; only Admins manage people. Enforced here, not in the UI alone.
        Gate::define('edit-songs', fn (User $u) => $u->active && $u->role->canEditSongs());
        Gate::define('edit-setlists', fn (User $u) => $u->active && $u->role->canEditSongs());
        // Who may start live mode and become the operator (an open question in docs/PLAN.md): Editors and Admins.
        // Anyone active can follow, and the operator may hand the role to anyone.
        Gate::define('lead-live', fn (User $u) => $u->active && $u->role->canEditSongs());
        // Anyone on the team may ask for a song's tracks. Taking requests off the queue (the splitting PC) and
        // retrying a failed one is for Editors and Admins.
        Gate::define('split-songs', fn (User $u) => $u->active && $u->role->canEditSongs());
        Gate::define('manage-people', fn (User $u) => $u->active && $u->role->canManagePeople());
    }
}
