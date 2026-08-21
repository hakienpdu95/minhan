<?php

namespace Modules\Campaign\Providers;

use Illuminate\Support\Facades\Gate;
use Modules\Campaign\Models\PilotCampaign;
use Modules\Campaign\Policies\CampaignPolicy;
use Nwidart\Modules\Support\ModuleServiceProvider;

class CampaignServiceProvider extends ModuleServiceProvider
{
    protected string $name = 'Campaign';

    protected string $nameLower = 'campaign';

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

        Gate::policy(PilotCampaign::class, CampaignPolicy::class);
    }
}
