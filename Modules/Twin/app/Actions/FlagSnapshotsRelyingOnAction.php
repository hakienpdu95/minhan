<?php

namespace Modules\Twin\Actions;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Lorisleiva\Actions\Concerns\AsAction;
use Modules\Appraisal\Enums\AppraisalFormStatus;
use Modules\Appraisal\Models\AppraisalCriterionResult;
use Modules\Twin\Models\TwinStateNode;
use Modules\Twin\Models\TwinUpdateEvent;

/** Căn cứ chấm điểm mất hiệu lực: gắn cảnh báo vào Bản sao số có điểm hiện hành đang dựa vào nó. Điểm giữ nguyên, chờ người chấm lại hoặc hủy phiếu. */
class FlagSnapshotsRelyingOnAction
{
    use AsAction;

    /** @param  Builder<AppraisalCriterionResult>  $results  các kết quả chấm đã viện dẫn căn cứ đó */
    public function handle(Builder $results, string $eventType, string $sourceType, string $sourceId): Collection
    {
        $resultIds = $results->whereHas('form', fn ($q) => $q->where('status', AppraisalFormStatus::Completed->value))->pluck('id');
        // Điểm hiện hành đã lấy từ đợt khác thì căn cứ của đợt cũ không còn ảnh hưởng, không được cảnh báo oan.
        $nodes = TwinStateNode::query()->whereHas('currentSnapshot.inputs', fn ($q) => $q->whereIn('reference_id', $resultIds))->get();
        if ($nodes->isEmpty()) {
            return collect();
        }

        $event   = TwinUpdateEvent::create(['event_type' => $eventType, 'source_object_type' => $sourceType, 'source_object_id' => $sourceId]);
        $flagged = $nodes->map(fn (TwinStateNode $node) => app(FlagInvalidatedSnapshotAction::class)->handle($node, $event))->filter()->values();
        $event->update(['processed_at' => now()]);

        return $flagged;
    }
}
