<?php

namespace Modules\CompetencyFramework\Actions;

use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsAction;
use Modules\ActivityLog\Core\ActivityLogger;
use Modules\CompetencyFramework\Models\CompetencyFramework;

class DestroyCompetencyFrameworkAction
{
    use AsAction;

    public function handle(CompetencyFramework $framework): string
    {
        $version = $framework->version;
        DB::transaction(function () use ($framework) {
            $framework->delete();
            ActivityLogger::record('competency', 'framework.deleted', $framework, ['actor_id' => auth()->id()] + $framework->only(['code', 'version', 'organization_id']));
        });

        return $version;
    }
}
