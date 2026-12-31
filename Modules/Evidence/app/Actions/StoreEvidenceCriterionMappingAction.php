<?php

namespace Modules\Evidence\Actions;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsAction;
use Modules\ActivityLog\Core\ActivityLogger;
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
        $evidence->assertConsent();

        return DB::transaction(function () use ($evidence, $actor, $data) {
            $mapping = $evidence->criterionMappings()->create([
                'criterion_id'      => $data->criterion_id,
                'mapping_source'    => EvidenceCriterionMappingSource::Manual->value,
                'relevance_score'   => $data->relevance_score,
                'confidence_score'  => $data->confidence_score,
                'status'            => $actor->can('evidence.verify') && ! $actor->person?->owns($evidence->person_id) && $evidence->submitted_by !== $actor->id // không tự xác nhận ánh xạ của mình
                    ? EvidenceCriterionMappingStatus::Confirmed->value
                    : EvidenceCriterionMappingStatus::Draft->value,
            ]);
            ActivityLogger::record('evidence', 'mapping.created', $evidence, ['mapping_id' => $mapping->id, 'criterion_id' => $mapping->criterion_id, 'status' => $mapping->status->value]);

            return $mapping;
        });
    }
}
