<?php

namespace Modules\Appraisal\Providers;

use Illuminate\Support\Facades\Gate;
use Modules\Appraisal\Models\AppraisalCycle;
use Modules\Appraisal\Models\AppraisalForm;
use Modules\Appraisal\Policies\AppraisalCyclePolicy;
use Modules\Appraisal\Policies\AppraisalFormPolicy;
use Nwidart\Modules\Support\ModuleServiceProvider;
use Illuminate\Console\Scheduling\Schedule;

class AppraisalServiceProvider extends ModuleServiceProvider
{
    /**
     * The name of the module.
     */
    protected string $name = 'Appraisal';

    /**
     * The lowercase version of the module name.
     */
    protected string $nameLower = 'appraisal';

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

        Gate::policy(AppraisalCycle::class, AppraisalCyclePolicy::class);
        Gate::policy(AppraisalForm::class, AppraisalFormPolicy::class);
    }
}
