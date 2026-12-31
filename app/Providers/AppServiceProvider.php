<?php

namespace App\Providers;

use App\Core\Auth\UserPermissionOverrideService;
use App\Core\Tenancy\CompanyContext;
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
        $this->app->singleton(CompanyContext::class, fn () => new CompanyContext);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::before(function (User $user, string $ability, array &$args = []): ?bool {
            if ($user->is_super_admin) {
                return true;
            }

            if (app(UserPermissionOverrideService::class)->isDenied($user, $ability)) {
                return false;
            }

            $guard = null;
            if (is_string($args[0] ?? null) && ! class_exists($args[0])) {
                $guard = array_shift($args);
            }

            if (method_exists($user, 'checkPermissionTo')) {
                return $user->checkPermissionTo($ability, $guard) ?: null;
            }

            return null;
        });
    }
}
