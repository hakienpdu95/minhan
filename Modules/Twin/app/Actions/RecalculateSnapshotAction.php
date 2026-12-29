<?php

namespace Modules\Twin\Actions;

use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsAction;
use Modules\Appraisal\Enums\AppraisalFormStatus;
use Modules\Appraisal\Models\AppraisalCriterionResult;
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
        $stateNode = TwinStateNode::firstOrCreate(
            ['person_id' => $subjectPersonId, 'competency_id' => $competencyId],
            ['status' => TwinStateNodeStatus::Active->value],
        );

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
        $result      = $scorer->score($ruleVersion, $rows);
        $level       = $result['score'] === null ? null : $this->roundDownToLevel($frameworkVersionId, $competencyId, $result['score']);

        $inputIds = $rows->pluck('id')->sort()->values();
        $hash = hash('sha256', implode('|', [$stateNode->id, ...$inputIds->all(), $ruleVersion->id]));

        $currentActive = TwinSnapshot::query()
            ->where('state_node_id', $stateNode->id)
            ->where('status', TwinSnapshotStatus::Active->value)
            ->first();

        if ($currentActive !== null && $currentActive->snapshot_hash === $hash) {
            return null;
        }

        return DB::transaction(function () use ($stateNode, $currentActive, $event, $frameworkVersionId, $ruleVersion, $result, $level, $hash, $rows) {
            $snapshot = TwinSnapshot::create([
                'state_node_id'           => $stateNode->id,
                'predecessor_snapshot_id' => $currentActive?->id,
                'version_number'          => ($currentActive?->version_number ?? 0) + 1,
                'trigger_event_id'        => $event->id,
                'framework_version_id'    => $frameworkVersionId,
                'scoring_rule_version_id' => $ruleVersion->id,
                'proficiency_level_id'    => $level?->id,
                'numeric_score'           => $result['score'],
                'confidence_level'        => $result['confidence'],
                'snapshot_hash'           => $hash,
                'has_invalidated_inputs'  => $rows->contains(fn (AppraisalCriterionResult $row) => $this->citesInvalidEvidence($row)),
                'status'                  => TwinSnapshotStatus::Active->value,
            ]);

            foreach ($rows as $row) {
                TwinSnapshotInput::create([
                    'snapshot_id'          => $snapshot->id,
                    'input_type'           => 'appraisal_criterion_result',
                    'reference_id'         => $row->id,
                    'contribution_weight'  => $result['weights'][$row->id] ?? 0,
                ]);
            }

            TwinSnapshotContext::create([
                'snapshot_id'                   => $snapshot->id,
                'organization_relationship_id'  => $stateNode->person()->first()?->activeMembership()?->id,
            ]);

            $currentActive?->update(['status' => TwinSnapshotStatus::Superseded->value]);
            $stateNode->update(['current_snapshot_id' => $snapshot->id]);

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
