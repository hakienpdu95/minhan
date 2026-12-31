<?php

namespace Modules\CompetencyFramework\Actions;

use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsAction;
use Modules\ActivityLog\Core\ActivityLogger;
use Modules\CompetencyFramework\Data\StoreCompetencyFrameworkData;
use Modules\CompetencyFramework\Enums\CompetencyFrameworkStatus;
use Modules\CompetencyFramework\Models\CompetencyFramework;

class StoreCompetencyFrameworkAction
{
    use AsAction;

    public function handle(StoreCompetencyFrameworkData $data): CompetencyFramework
    {
        return DB::transaction(function () use ($data) {
            $framework = CompetencyFramework::create([
                'organization_id' => CompetencyFramework::ownerId($data->owner),
                'code'        => $data->code,
                'name'        => $data->name,
                'version'     => $data->version,
                'status'      => CompetencyFrameworkStatus::Draft->value,
                'description' => $data->description,
            ]);
            ActivityLogger::record('competency', 'framework.created', $framework, ['actor_id' => auth()->id()] + $framework->only(['code', 'version', 'organization_id']));

            return $framework;
        });
    }
}
