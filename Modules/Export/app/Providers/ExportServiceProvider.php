<?php

namespace Modules\Export\Providers;

use Illuminate\Support\Facades\Gate;
use Modules\Export\Models\ExportRequest;
use Modules\Export\Policies\ExportRequestPolicy;
use Nwidart\Modules\Support\ModuleServiceProvider;

class ExportServiceProvider extends ModuleServiceProvider
{
    protected string $name = 'Export';

    protected string $nameLower = 'export';

    protected array $providers = [
        RouteServiceProvider::class,
    ];

    public function boot(): void
    {
        parent::boot();

        Gate::policy(ExportRequest::class, ExportRequestPolicy::class);
    }
}
