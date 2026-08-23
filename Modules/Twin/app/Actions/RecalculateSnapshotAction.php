<?php

namespace Modules\Twin\Actions;

use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsAction;
use Modules\Appraisal\Enums\AppraisalFormStatus;
use Modules\Appraisal\Models\AppraisalCriterionResult;
use Modules\CompetencyFramework\Models\FrameworkCompetency;
use Modules\CompetencyFramework\Models\ProficiencyLevel;
use Modules\RulesEngine\Engine\RuleExecutor;
use Modules\RulesEngine\Enums\ScoringRuleVersionStatus;
use Modules\RulesEngine\Models\ScoringRuleVersion;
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
            ->whereHas('form', function ($q) use ($cycleId, $subjectPersonId) {
                $q->where('status', AppraisalFormStatus::Completed->value)
                    ->whereHas('assignment', function ($q2) use ($cycleId, $subjectPersonId) {
                        $q2->where('cycle_id', $cycleId)->where('subject_person_id', $subjectPersonId);
                    });
            })
            ->get();

        $validRows = $rows->reject(fn (AppraisalCriterionResult $r) => $r->is_insufficient_data);

        $ruleVersion = ScoringRuleVersion::query()
            ->where('status', ScoringRuleVersionStatus::Active->value)
            ->first();

        if ($ruleVersion === null) {
            throw new \DomainException('Chưa có phiên bản quy tắc tính điểm nào đang hiệu lực để tổng hợp Bản sao số.');
        }

        $weights = [];
        $candidate = [
            'proficiency_level_id' => null,
            'numeric_score'        => null,
            'confidence_level'     => null,
        ];

        if ($validRows->isNotEmpty()) {
            $result = app(RuleExecutor::class)->execute($ruleVersion, $validRows->map(fn ($r) => [
                'id'    => $r->id,
                'score' => (float) $r->numeric_score,
            ])->all());

            $level = $this->roundDownToLevel($frameworkVersionId, $competencyId, $result['score']);

            $candidate = [
                'proficiency_level_id' => $level?->id,
                'numeric_score'        => round($result['score'], 2),
                'confidence_level'     => $validRows->min('confidence_level'),
            ];
            $weights = $result['weights'];
        }

        $inputIds = $rows->pluck('id')->sort()->values();
        $hash = hash('sha256', implode('|', [$stateNode->id, ...$inputIds->all(), $ruleVersion->id]));

        $currentActive = TwinSnapshot::query()
            ->where('state_node_id', $stateNode->id)
            ->where('status', TwinSnapshotStatus::Active->value)
            ->first();

        if ($currentActive !== null && $currentActive->snapshot_hash === $hash) {
            return null;
        }

        return DB::transaction(function () use ($stateNode, $currentActive, $event, $frameworkVersionId, $ruleVersion, $candidate, $hash, $rows, $weights) {
            $snapshot = TwinSnapshot::create([
                'state_node_id'           => $stateNode->id,
                'predecessor_snapshot_id' => $currentActive?->id,
                'version_number'          => ($currentActive?->version_number ?? 0) + 1,
                'trigger_event_id'        => $event->id,
                'framework_version_id'    => $frameworkVersionId,
                'scoring_rule_version_id' => $ruleVersion->id,
                'proficiency_level_id'    => $candidate['proficiency_level_id'],
                'numeric_score'           => $candidate['numeric_score'],
                'confidence_level'        => $candidate['confidence_level'],
                'snapshot_hash'           => $hash,
                'status'                  => TwinSnapshotStatus::Active->value,
            ]);

            foreach ($rows as $row) {
                TwinSnapshotInput::create([
                    'snapshot_id'          => $snapshot->id,
                    'input_type'           => 'appraisal_criterion_result',
                    'reference_id'         => $row->id,
                    'contribution_weight'  => $weights[$row->id] ?? 0,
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
