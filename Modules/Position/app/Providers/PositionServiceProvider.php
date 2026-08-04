<?php

namespace Modules\Position\Providers;

use Illuminate\Support\Facades\Gate;
use Modules\Position\Models\Position;
use Modules\Position\Policies\PositionPolicy;
use Nwidart\Modules\Support\ModuleServiceProvider;

class PositionServiceProvider extends ModuleServiceProvider
{
    protected string $name = 'Position';

    protected string $nameLower = 'position';

    protected array $providers = [
        RouteServiceProvider::class,
    ];

    public function boot(): void
    {
        parent::boot();

        Gate::policy(Position::class, PositionPolicy::class);
    }
}
