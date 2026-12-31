<?php

namespace Modules\Twin\Actions;

use App\Models\Membership;
use App\Support\TwinConsent;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsAction;
use Modules\ActivityLog\Core\ActivityLogger;
use Modules\Appraisal\Enums\AppraisalFormStatus;
use Modules\Appraisal\Models\AppraisalCriterionResult;
use Modules\Appraisal\Models\AppraisalCycle;
use Modules\Appraisal\Services\CompetencyScorer;
use Modules\CompetencyFramework\Models\FrameworkCompetency;
use Modules\CompetencyFramework\Models\ProficiencyLevel;
use Modules\Evidence\Enums\EvidenceCriterionMappingStatus;
use Modules\Evidence\Enums\EvidenceVerificationStatus;
use Modules\Evidence\Models\EvidenceCriterionMapping;
use Modules\Twin\Enums\TwinSnapshotStatus;
use Modules\Twin\Enums\TwinStateNodeStatus;
use Modules\Twin\Models\TwinSnapshot;
use Modules\Twin\Models\TwinSnapshotContext;
use Modules\Twin\Models\TwinSnapshotInput;
use Modules\Twin\Models\TwinStateNode;
use Modules\Twin\Models\TwinUpdateEvent;
use Modules\Twin\Support\SnapshotHash;

class RecalculateSnapshotAction
{
    use AsAction;

    public function handle(
        string $subjectPersonId,
        string $competencyId,
        string $cycleId,
        string $frameworkVersionId,
        TwinUpdateEvent $event,
    ): ?TwinSnapshot {
        $organizationId = AppraisalCycle::withTrashed()->whereKey($cycleId)->value('organization_id');
        $event->event_type === ProcessFormVoidedAction::EVENT || TwinConsent::assert($subjectPersonId, $organizationId);

        $rows = AppraisalCriterionResult::query()
            ->where('competency_id', $competencyId)
            ->whereHas('form', function ($q) use ($cycleId, $subjectPersonId, $frameworkVersionId) {
                $q->where('status', AppraisalFormStatus::Completed->value)
                    ->where('framework_version_id', $frameworkVersionId)
                    ->whereHas('assignment', function ($q2) use ($cycleId, $subjectPersonId) {
                        $q2->where('cycle_id', $cycleId)->where('subject_person_id', $subjectPersonId);
                    });
            })
            ->with('resultEvidences.mapping.evidence.verification')
            ->get();

        $scorer      = app(CompetencyScorer::class);
        $ruleVersion = $scorer->ruleFor($frameworkVersionId);
        // Mới có phiếu tự đánh giá thì chưa ra kết quả: không chụp bản trống đè lên kết quả của đợt trước. Hủy phiếu thì vẫn phải tính lại.
        if ($event->event_type !== ProcessFormVoidedAction::EVENT && ! $scorer->countsAny($ruleVersion, $rows)) {
            return null;
        }
        $result      = $scorer->score($ruleVersion, $rows);
        $level       = $result['score'] === null ? null : $this->roundDownToLevel($frameworkVersionId, $competencyId, $result['score']);

        $stateNode = TwinStateNode::firstOrCreate(
            ['person_id' => $subjectPersonId, 'competency_id' => $competencyId, 'organization_id' => $organizationId],
            ['status' => TwinStateNodeStatus::Active->value],
        );

        $currentActive = TwinSnapshot::query()
            ->where('state_node_id', $stateNode->id)
            ->where('status', TwinSnapshotStatus::Active->value)
            ->first();

        $snapshot = new TwinSnapshot([
            'state_node_id'           => $stateNode->id,
            'predecessor_snapshot_id' => $currentActive?->id,
            'version_number'          => ($currentActive?->version_number ?? 0) + 1,
            'trigger_event_id'        => $event->id,
            'framework_version_id'    => $frameworkVersionId,
            'scoring_rule_version_id' => $ruleVersion->id,
            'proficiency_level_id'    => $level?->id,
            // Ghi đúng dạng CSDL lưu, để băm lúc tạo và băm lúc kiểm tra cho cùng kết quả.
            'numeric_score'           => $result['score'] === null ? null : number_format($result['score'], 2, '.', ''),
            'confidence_level'        => $result['confidence'],
            'has_invalidated_inputs'  => $rows->contains(fn (AppraisalCriterionResult $row) => $this->citesInvalidEvidence($row)),
            'hash_version'            => SnapshotHash::VERSION,
            'status'                  => TwinSnapshotStatus::Active->value,
        ]);
        $inputs = $rows->map(fn (AppraisalCriterionResult $row) => new TwinSnapshotInput([
            'input_type'          => 'appraisal_criterion_result',
            'reference_id'        => $row->id,
            'contribution_weight' => number_format($result['weights'][$row->id] ?? 0, 4, '.', ''),
        ]))->toBase();

        if ($currentActive !== null && SnapshotHash::content($currentActive, $currentActive->inputs()->get()) === SnapshotHash::content($snapshot, $inputs)) {
            return null;
        }

        return DB::transaction(function () use ($stateNode, $currentActive, $snapshot, $inputs) {
            $snapshot->snapshot_hash = SnapshotHash::of($snapshot, $inputs, $currentActive?->snapshot_hash);
            $snapshot->save();
            $snapshot->inputs()->saveMany($inputs);

            TwinSnapshotContext::create([
                'snapshot_id'                   => $snapshot->id,
                'organization_relationship_id'  => Membership::whereIn('person_id', $stateNode->person->groupIds())->where('organization_id', $stateNode->organization_id)->activeNow()->value('id'),
            ]);

            $currentActive?->update(['status' => TwinSnapshotStatus::Superseded->value]);
            $stateNode->update(['current_snapshot_id' => $snapshot->id]);

            ActivityLogger::record('twin', 'snapshot.created', $snapshot, ['person_id' => $stateNode->person_id, 'competency_id' => $stateNode->competency_id, 'version' => $snapshot->version_number, 'score' => $snapshot->numeric_score]);

            return $snapshot;
        });
    }

    /** Phiếu cũ viện dẫn minh chứng đã bị thu hồi vẫn còn trong đợt: chấm thêm phiếu mới không được làm mất cảnh báo. */
    private function citesInvalidEvidence(AppraisalCriterionResult $row): bool
    {
        return $row->resultEvidences->pluck('mapping')->filter()->contains(fn (EvidenceCriterionMapping $mapping) => $mapping->status === EvidenceCriterionMappingStatus::Rejected
            || in_array($mapping->evidence?->verification?->verification_status, [EvidenceVerificationStatus::Revoked, EvidenceVerificationStatus::Expired], true));
    }

    private function roundDownToLevel(string $frameworkVersionId, string $competencyId, float $score): ?ProficiencyLevel
    {
        $competencyVersionId = FrameworkCompetency::query()
            ->where('framework_version_id', $frameworkVersionId)
            ->whereHas('competencyVersion', fn ($q) => $q->where('competency_id', $competencyId))
            ->value('competency_version_id');

        if ($competencyVersionId === null) {
            return null;
        }

        return ProficiencyLevel::query()
            ->where('competency_version_id', $competencyVersionId)
            ->where('level_value', '<=', (int) floor($score))
            ->orderByDesc('level_value')
            ->first();
    }
}
