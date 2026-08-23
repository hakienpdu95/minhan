<?php

namespace Modules\Twin\Providers;

use Illuminate\Support\Facades\Gate;
use Modules\Twin\Models\TwinStateNode;
use Modules\Twin\Policies\TwinStateNodePolicy;
use Nwidart\Modules\Support\ModuleServiceProvider;
use Illuminate\Console\Scheduling\Schedule;

class TwinServiceProvider extends ModuleServiceProvider
{
    /**
     * The name of the module.
     */
    protected string $name = 'Twin';

    /**
     * The lowercase version of the module name.
     */
    protected string $nameLower = 'twin';

    /**
     * Command classes to register.
     *
     * @var string[]
     */
    // protected array $commands = [];

    /**
     * Provider classes to register.
     *
     * @var string[]
     */
    protected array $providers = [
        EventServiceProvider::class,
        RouteServiceProvider::class,
    ];

    /**
     * Define module schedules.
     * 
     * @param $schedule
     */
    // protected function configureSchedules(Schedule $schedule): void
    // {
    //     $schedule->command('inspire')->hourly();
    // }

    public function boot(): void
    {
        parent::boot();

        Gate::policy(TwinStateNode::class, TwinStateNodePolicy::class);
    }
}
