<?php

namespace Modules\Evidence\Actions;

use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsAction;
use Modules\ActivityLog\Core\ActivityLogger;
use Modules\Evidence\Enums\ClarificationRequestStatus;
use Modules\Evidence\Models\EvidenceClarificationRequest;

class ResolveClarificationRequestAction
{
    use AsAction;

    public function handle(EvidenceClarificationRequest $request): EvidenceClarificationRequest
    {
        DB::transaction(function () use ($request) {
            $request->update([
                'status' => ClarificationRequestStatus::Resolved->value,
            ]);
            ActivityLogger::record('evidence', 'clarification.resolved', $request->evidence, ['request_id' => $request->id]);
        });

        return $request;
    }
}
