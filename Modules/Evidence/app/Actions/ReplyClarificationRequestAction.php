<?php

namespace Modules\Evidence\Actions;

use App\Models\Person;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsAction;
use Modules\ActivityLog\Core\ActivityLogger;
use Modules\Evidence\Data\ReplyClarificationRequestData;
use Modules\Evidence\Enums\ClarificationRequestStatus;
use Modules\Evidence\Models\EvidenceClarificationReply;
use Modules\Evidence\Models\EvidenceClarificationRequest;

class ReplyClarificationRequestAction
{
    use AsAction;

    public function handle(EvidenceClarificationRequest $request, Person $sender, ReplyClarificationRequestData $data): EvidenceClarificationReply
    {
        $request->evidence->assertConsent();

        return DB::transaction(function () use ($request, $sender, $data) {
            $attachedFileId = null;

            if ($data->file !== null) {
                $file = AttachEvidenceFileAction::run($request->evidence, $data->file);
                $attachedFileId = $file->id;
            }

            $reply = $request->replies()->create([
                'sender_id'                  => $sender->id,
                'content'                     => $data->content,
                'attached_evidence_file_id'   => $attachedFileId,
                'sent_at'                     => now(),
            ]);

            $request->update([
                'status' => ClarificationRequestStatus::Answered->value,
            ]);

            ActivityLogger::record('evidence', 'clarification.replied', $request->evidence, ['request_id' => $request->id, 'has_file' => $attachedFileId !== null]);

            return $reply;
        });
    }
}
