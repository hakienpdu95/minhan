<?php

namespace Modules\Evidence\Actions;

use App\Models\Person;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsAction;
use Modules\ActivityLog\Core\ActivityLogger;
use Modules\Evidence\Data\StoreClarificationRequestData;
use Modules\Evidence\Enums\ClarificationRequestStatus;
use Modules\Evidence\Models\Evidence;
use Modules\Evidence\Models\EvidenceClarificationRequest;

class StoreClarificationRequestAction
{
    use AsAction;

    public function handle(Evidence $evidence, Person $requester, StoreClarificationRequestData $data): EvidenceClarificationRequest
    {
        $evidence->assertConsent();

        return DB::transaction(function () use ($evidence, $requester, $data) {
            $request = $evidence->clarificationRequests()->create([
                'requester_id'  => $requester->id,
                'request_type'  => $data->request_type,
                'title'         => $data->title,
                'status'        => ClarificationRequestStatus::Open->value,
                'due_date'      => $data->due_date,
            ]);
            ActivityLogger::record('evidence', 'clarification.requested', $evidence, ['request_id' => $request->id]);

            return $request;
        });
    }
}
