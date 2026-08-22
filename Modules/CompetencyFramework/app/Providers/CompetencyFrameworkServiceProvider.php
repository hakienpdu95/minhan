<?php

namespace Modules\CompetencyFramework\Providers;

use Illuminate\Support\Facades\Gate;
use Modules\CompetencyFramework\Models\CompetencyFramework;
use Modules\CompetencyFramework\Policies\CompetencyFrameworkPolicy;
use Nwidart\Modules\Support\ModuleServiceProvider;
use Illuminate\Console\Scheduling\Schedule;

class CompetencyFrameworkServiceProvider extends ModuleServiceProvider
{
    /**
     * The name of the module.
     */
    protected string $name = 'CompetencyFramework';

    /**
     * The lowercase version of the module name.
     */
    protected string $nameLower = 'competencyframework';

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

        Gate::policy(CompetencyFramework::class, CompetencyFrameworkPolicy::class);
    }
}
