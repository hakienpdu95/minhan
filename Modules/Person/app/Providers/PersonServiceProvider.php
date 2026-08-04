<?php

namespace Modules\Person\Providers;

use Illuminate\Support\Facades\Gate;
use Modules\Person\Console\Commands\BackfillPersonsFromEmployeesCommand;
use Modules\Person\Models\Assignment;
use Modules\Person\Models\Invitation;
use Modules\Person\Models\Person;
use Modules\Person\Policies\AssignmentPolicy;
use Modules\Person\Policies\InvitationPolicy;
use Modules\Person\Policies\PersonPolicy;
use Nwidart\Modules\Support\ModuleServiceProvider;

class PersonServiceProvider extends ModuleServiceProvider
{
    protected string $name = 'Person';

    protected string $nameLower = 'person';

    protected array $providers = [
        RouteServiceProvider::class,
    ];

    public function boot(): void
    {
        parent::boot();

        Gate::policy(Person::class, PersonPolicy::class);
        Gate::policy(Assignment::class, AssignmentPolicy::class);
        Gate::policy(Invitation::class, InvitationPolicy::class);

        if ($this->app->runningInConsole()) {
            $this->commands([
                BackfillPersonsFromEmployeesCommand::class,
            ]);
        }
    }
}
