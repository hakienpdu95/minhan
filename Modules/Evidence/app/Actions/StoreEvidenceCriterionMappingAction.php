<?php

namespace Modules\Evidence\Actions;

use App\Models\User;
use Lorisleiva\Actions\Concerns\AsAction;
use Modules\Evidence\Data\StoreEvidenceCriterionMappingData;
use Modules\Evidence\Enums\EvidenceCriterionMappingSource;
use Modules\Evidence\Enums\EvidenceCriterionMappingStatus;
use Modules\Evidence\Models\Evidence;
use Modules\Evidence\Models\EvidenceCriterionMapping;

class StoreEvidenceCriterionMappingAction
{
    use AsAction;

    public function handle(Evidence $evidence, User $actor, StoreEvidenceCriterionMappingData $data): EvidenceCriterionMapping
    {
        return $evidence->criterionMappings()->create([
            'criterion_id'      => $data->criterion_id,
            'mapping_source'    => EvidenceCriterionMappingSource::Manual->value,
            'relevance_score'   => $data->relevance_score,
            'confidence_score'  => $data->confidence_score,
            'status'            => $actor->can('evidence.verify')
                ? EvidenceCriterionMappingStatus::Confirmed->value
                : EvidenceCriterionMappingStatus::Draft->value,
        ]);
    }
}
