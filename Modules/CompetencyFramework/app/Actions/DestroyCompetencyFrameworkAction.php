<?php

namespace Modules\CompetencyFramework\Actions;

use Lorisleiva\Actions\Concerns\AsAction;
use Modules\CompetencyFramework\Models\CompetencyFramework;

class DestroyCompetencyFrameworkAction
{
    use AsAction;

    public function handle(CompetencyFramework $framework): string
    {
        $version = $framework->version;
        $framework->delete();

        return $version;
    }
}
