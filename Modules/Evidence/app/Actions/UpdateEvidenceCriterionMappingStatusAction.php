<?php

namespace Modules\Evidence\Actions;

use Lorisleiva\Actions\Concerns\AsAction;
use Modules\Evidence\Enums\EvidenceCriterionMappingStatus;
use Modules\Evidence\Models\EvidenceCriterionMapping;

class UpdateEvidenceCriterionMappingStatusAction
{
    use AsAction;

    public function handle(EvidenceCriterionMapping $mapping, EvidenceCriterionMappingStatus $status): EvidenceCriterionMapping
    {
        $mapping->update([
            'status' => $status->value,
        ]);

        return $mapping;
    }
}
