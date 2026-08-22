<?php

namespace Modules\RoleProfile\Providers;

use Illuminate\Support\Facades\Gate;
use Modules\RoleProfile\Models\JobPosition;
use Modules\RoleProfile\Models\RoleProfile;
use Modules\RoleProfile\Policies\JobPositionPolicy;
use Modules\RoleProfile\Policies\RoleProfilePolicy;
use Nwidart\Modules\Support\ModuleServiceProvider;

class RoleProfileServiceProvider extends ModuleServiceProvider
{
    protected string $name = 'RoleProfile';

    protected string $nameLower = 'roleprofile';

    protected array $providers = [
        EventServiceProvider::class,
        RouteServiceProvider::class,
    ];

    public function register(): void
    {
        parent::register();
    }

    public function boot(): void
    {
        parent::boot();

        Gate::policy(JobPosition::class, JobPositionPolicy::class);
        Gate::policy(RoleProfile::class, RoleProfilePolicy::class);
    }
}
