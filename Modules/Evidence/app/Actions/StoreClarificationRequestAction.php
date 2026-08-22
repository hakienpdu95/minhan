<?php

namespace Modules\Evidence\Actions;

use App\Models\Person;
use Lorisleiva\Actions\Concerns\AsAction;
use Modules\Evidence\Data\StoreClarificationRequestData;
use Modules\Evidence\Enums\ClarificationRequestStatus;
use Modules\Evidence\Models\Evidence;
use Modules\Evidence\Models\EvidenceClarificationRequest;

class StoreClarificationRequestAction
{
    use AsAction;

    public function handle(Evidence $evidence, Person $requester, StoreClarificationRequestData $data): EvidenceClarificationRequest
    {
        return $evidence->clarificationRequests()->create([
            'requester_id'  => $requester->id,
            'request_type'  => $data->request_type,
            'title'         => $data->title,
            'status'        => ClarificationRequestStatus::Open->value,
            'due_date'      => $data->due_date,
        ]);
    }
}
