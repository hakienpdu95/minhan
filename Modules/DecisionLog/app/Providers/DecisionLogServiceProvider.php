<?php

namespace Modules\DecisionLog\Providers;

use Illuminate\Support\Facades\Gate;
use Modules\DecisionLog\Models\OpenDecision;
use Modules\DecisionLog\Policies\OpenDecisionPolicy;
use Nwidart\Modules\Support\ModuleServiceProvider;

class DecisionLogServiceProvider extends ModuleServiceProvider
{
    protected string $name = 'DecisionLog';

    protected string $nameLower = 'decisionlog';

    protected array $providers = [
        RouteServiceProvider::class,
    ];

    public function boot(): void
    {
        parent::boot();

        Gate::policy(OpenDecision::class, OpenDecisionPolicy::class);
    }
}
