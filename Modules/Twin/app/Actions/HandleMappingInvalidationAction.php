<?php

namespace Modules\Twin\Actions;

use Illuminate\Support\Collection;
use Lorisleiva\Actions\Concerns\AsAction;
use Modules\Appraisal\Models\AppraisalCriterionResult;
use Modules\Evidence\Models\EvidenceCriterionMapping;

class HandleMappingInvalidationAction
{
    use AsAction;

    public function handle(EvidenceCriterionMapping $mapping): Collection
    {
        return app(FlagSnapshotsRelyingOnAction::class)->handle(
            AppraisalCriterionResult::query()->whereHas('resultEvidences', fn ($q) => $q->where('mapping_id', $mapping->id)),
            'mapping_invalidated', 'evidence_criterion_mapping', $mapping->id,
        );
    }
}
