<?php

namespace App\Providers;

use App\Models\SystemSetting;
use App\Models\User;
use App\Support\Settings;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(\App\Services\AlertService::class);
    }

    public function boot(): void
    {
        // Role-based access control: every ability name is a permission code (e.g. "books.manage").
        Gate::before(fn (User $user, string $ability) => $user->hasPermission($ability) ? true : null);

        SystemSetting::saved(fn () => Settings::flush());

        Paginator::defaultView('partials.pagination');
    }
}
