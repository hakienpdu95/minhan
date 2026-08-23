<?php

namespace Modules\Evidence\Actions;

use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsAction;
use Modules\Evidence\Enums\EvidenceCriterionMappingStatus;
use Modules\Evidence\Models\EvidenceCriterionMapping;
use Modules\Twin\Actions\HandleMappingInvalidationAction;

class UpdateEvidenceCriterionMappingStatusAction
{
    use AsAction;

    public function handle(EvidenceCriterionMapping $mapping, EvidenceCriterionMappingStatus $status): EvidenceCriterionMapping
    {
        return DB::transaction(function () use ($mapping, $status) {
            $fromStatus = $mapping->status;

            $mapping->update([
                'status' => $status->value,
            ]);

            if ($status === EvidenceCriterionMappingStatus::Rejected
                && $fromStatus === EvidenceCriterionMappingStatus::Confirmed) {
                app(HandleMappingInvalidationAction::class)->handle($mapping);
            }

            return $mapping;
        });
    }
}
