<?php

namespace Modules\Twin\Actions;

use Illuminate\Support\Collection;
use Lorisleiva\Actions\Concerns\AsAction;
use Modules\Appraisal\Models\AppraisalForm;
use Modules\Twin\Models\TwinStateNode;
use Modules\Twin\Models\TwinUpdateEvent;

/** Hủy phiếu đã chốt thì tính lại các Bản sao số đang dựa vào phiếu đó; snapshot cũ vẫn giữ trong lịch sử. */
class ProcessFormVoidedAction
{
    use AsAction;

    public const EVENT = 'appraisal_form_voided';

    public function handle(AppraisalForm $form): Collection
    {
        $results = $form->criterionResults()->get();
        // Snapshot hiện hành đã dựa trên đợt khác thì phiếu cũ không còn ảnh hưởng, không được kéo điểm về đợt cũ.
        $nodes = TwinStateNode::query()->where('person_id', $form->assignment->subject_person_id)
            ->where('organization_id', $form->assignment->organizationId())
            ->whereIn('competency_id', $results->pluck('competency_id'))
            ->whereHas('currentSnapshot.inputs', fn ($q) => $q->whereIn('reference_id', $results->pluck('id')))
            ->get();
        if ($nodes->isEmpty()) {
            return collect();
        }

        $event = TwinUpdateEvent::create([
            'event_type'         => self::EVENT,
            'source_object_type' => 'appraisal_form',
            'source_object_id'   => $form->id,
        ]);
        $snapshots = $nodes->map(fn (TwinStateNode $node) => app(RecalculateSnapshotAction::class)->handle(
            subjectPersonId: $node->person_id,
            competencyId: $node->competency_id,
            cycleId: $form->assignment->cycle_id,
            frameworkVersionId: $form->framework_version_id,
            event: $event,
        ))->filter()->values();
        $event->update(['processed_at' => now()]);

        return $snapshots;
    }
}
