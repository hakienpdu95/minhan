<?php

namespace Modules\Twin\Actions;

use Illuminate\Support\Collection;
use Lorisleiva\Actions\Concerns\AsAction;
use Modules\Appraisal\Enums\AppraisalFormStatus;
use Modules\Appraisal\Models\AppraisalCriterionResult;
use Modules\Appraisal\Models\AppraisalForm;
use Modules\Appraisal\Services\CompetencyScorer;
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
        // Đợt không còn phiếu nào tính điểm thì thử quay về kết quả đợt trước; không quay về được mới tính lại thành "Chưa đủ dữ liệu".
        $snapshots = $nodes->map(fn (TwinStateNode $node) => ($this->cycleStillScores($form, $node) ? null : app(RestorePreviousSnapshotAction::class)->handle($node, $form->assignment->cycle_id, $event)) ?? app(RecalculateSnapshotAction::class)->handle(
            subjectPersonId: $node->person_id,
            competencyId: $node->competency_id,
            cycleId: $form->assignment->cycle_id,
            frameworkVersionId: $form->framework_version_id,
            event: $event,
        ))->filter()->values();
        $event->update(['processed_at' => now()]);

        return $snapshots;
    }

    private function cycleStillScores(AppraisalForm $form, TwinStateNode $node): bool
    {
        $scorer = app(CompetencyScorer::class);
        $rows   = AppraisalCriterionResult::where('competency_id', $node->competency_id)->whereHas('form', fn ($q) => $q->where('status', AppraisalFormStatus::Completed)->where('framework_version_id', $form->framework_version_id)
            ->whereHas('assignment', fn ($a) => $a->where('cycle_id', $form->assignment->cycle_id)->where('subject_person_id', $node->person_id)))->get();

        return $scorer->countsAny($scorer->ruleFor($form->framework_version_id), $rows);
    }
}
