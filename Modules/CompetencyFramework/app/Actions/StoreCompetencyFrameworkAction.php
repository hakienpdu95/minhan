<?php

namespace Modules\CompetencyFramework\Actions;

use Lorisleiva\Actions\Concerns\AsAction;
use Modules\CompetencyFramework\Data\StoreCompetencyFrameworkData;
use Modules\CompetencyFramework\Enums\CompetencyFrameworkStatus;
use Modules\CompetencyFramework\Models\CompetencyFramework;

class StoreCompetencyFrameworkAction
{
    use AsAction;

    public function handle(StoreCompetencyFrameworkData $data): CompetencyFramework
    {
        return CompetencyFramework::create([
            'organization_id' => CompetencyFramework::ownerId($data->owner),
            'code'        => $data->code,
            'name'        => $data->name,
            'version'     => $data->version,
            'status'      => CompetencyFrameworkStatus::Draft->value,
            'description' => $data->description,
        ]);
    }
}
