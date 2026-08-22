<?php

namespace Modules\RulesEngine\Providers;

use Illuminate\Support\Facades\Gate;
use Modules\RulesEngine\Models\ScoringRuleFamily;
use Modules\RulesEngine\Policies\ScoringRuleFamilyPolicy;
use Nwidart\Modules\Support\ModuleServiceProvider;
use Illuminate\Console\Scheduling\Schedule;

class RulesEngineServiceProvider extends ModuleServiceProvider
{
    /**
     * The name of the module.
     */
    protected string $name = 'RulesEngine';

    /**
     * The lowercase version of the module name.
     */
    protected string $nameLower = 'rulesengine';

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

        Gate::policy(ScoringRuleFamily::class, ScoringRuleFamilyPolicy::class);
    }
}
