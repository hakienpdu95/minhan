<?php

namespace Modules\Evidence\Actions;

use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsAction;
use Modules\ActivityLog\Core\ActivityLogger;
use Modules\Evidence\Enums\EvidenceCriterionMappingStatus;
use Modules\Evidence\Models\EvidenceCriterionMapping;
use Modules\Twin\Actions\HandleMappingInvalidationAction;

class UpdateEvidenceCriterionMappingStatusAction
{
    use AsAction;

    public function handle(EvidenceCriterionMapping $mapping, EvidenceCriterionMappingStatus $status): EvidenceCriterionMapping
    {
        $mapping->evidence->assertConsent();

        return DB::transaction(function () use ($mapping, $status) {
            $fromStatus = $mapping->status;

            $mapping->update([
                'status' => $status->value,
            ]);

            if ($status === EvidenceCriterionMappingStatus::Rejected
                && $fromStatus === EvidenceCriterionMappingStatus::Confirmed) {
                app(HandleMappingInvalidationAction::class)->handle($mapping);
            }

            ActivityLogger::record('evidence', "mapping.{$status->value}", $mapping->evidence, ['mapping_id' => $mapping->id, 'from' => $fromStatus->value]);

            return $mapping;
        });
    }
}
