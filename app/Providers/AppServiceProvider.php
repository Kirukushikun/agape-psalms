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
        Gate::define('manage-people', fn (User $u) => $u->active && $u->role->canManagePeople());
    }
}
