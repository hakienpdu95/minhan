<?php

namespace Modules\Evidence\Actions;

use Lorisleiva\Actions\Concerns\AsAction;
use Modules\Evidence\Enums\ClarificationRequestStatus;
use Modules\Evidence\Models\EvidenceClarificationRequest;

class ResolveClarificationRequestAction
{
    use AsAction;

    public function handle(EvidenceClarificationRequest $request): EvidenceClarificationRequest
    {
        $request->update([
            'status' => ClarificationRequestStatus::Resolved->value,
        ]);

        return $request;
    }
}
