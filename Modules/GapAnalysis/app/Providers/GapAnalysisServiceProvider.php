<?php

namespace Modules\GapAnalysis\Providers;

use Illuminate\Support\Facades\Gate;
use Modules\GapAnalysis\Models\DevelopmentPlan;
use Modules\GapAnalysis\Models\GapAnalysis;
use Modules\GapAnalysis\Policies\DevelopmentPlanPolicy;
use Modules\GapAnalysis\Policies\GapAnalysisPolicy;
use Nwidart\Modules\Support\ModuleServiceProvider;
use Illuminate\Console\Scheduling\Schedule;

class GapAnalysisServiceProvider extends ModuleServiceProvider
{
    /**
     * The name of the module.
     */
    protected string $name = 'GapAnalysis';

    /**
     * The lowercase version of the module name.
     */
    protected string $nameLower = 'gapanalysis';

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

        Gate::policy(GapAnalysis::class, GapAnalysisPolicy::class);
        Gate::policy(DevelopmentPlan::class, DevelopmentPlanPolicy::class);
    }
}
