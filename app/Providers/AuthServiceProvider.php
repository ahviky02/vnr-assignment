<?php

namespace App\Providers;

use App\Models\User;
use App\Policies\AnalyticsPolicy;
use Illuminate\Support\Facades\Gate;
use Illuminate\Foundation\Support\Providers\AuthServiceProvider as ServiceProvider;

class AuthServiceProvider extends ServiceProvider
{
    /**
     * The model to policy mappings for the application.
     *
     * @var array<class-string, class-string>
     */
    protected $policies = [
        //
    ];

    /**
     * Register any authentication / authorization services.
     */
    public function boot(): void
    {
        // Define Gates for Analytics
        Gate::define('view-analytics', [AnalyticsPolicy::class, 'view']);
        Gate::define('export-analytics', [AnalyticsPolicy::class, 'export']);
        Gate::define('aggregate-analytics', [AnalyticsPolicy::class, 'aggregate']);
        Gate::define('modify-analytics', [AnalyticsPolicy::class, 'modify']);
        Gate::define('admin-access', [AnalyticsPolicy::class, 'admin']);

        // Super admin - can do everything
        Gate::before(function (User $user) {
            if ($user->role === 'admin') {
                return true;
            }
        });
    }
}
