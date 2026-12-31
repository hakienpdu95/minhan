<?php

namespace Modules\Twin\Actions;

use Illuminate\Support\Collection;
use Lorisleiva\Actions\Concerns\AsAction;
use Modules\Appraisal\Models\AppraisalCriterionResult;
use Modules\Evidence\Models\Evidence;

class HandleEvidenceRevocationAction
{
    use AsAction;

    public function handle(Evidence $evidence): Collection
    {
        return app(FlagSnapshotsRelyingOnAction::class)->handle(
            AppraisalCriterionResult::query()->whereHas('resultEvidences.mapping', fn ($q) => $q->where('evidence_id', $evidence->id)),
            'evidence_invalidated', 'evidence', $evidence->id,
        );
    }
}
