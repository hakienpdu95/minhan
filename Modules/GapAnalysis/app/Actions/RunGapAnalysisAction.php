<?php

namespace Modules\GapAnalysis\Actions;

use App\Models\Person;
use App\Support\TwinConsent;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsAction;
use Modules\ActivityLog\Core\ActivityLogger;
use Modules\GapAnalysis\Enums\GapAnalysisStatus;
use Modules\GapAnalysis\Enums\GapCategory;
use Modules\GapAnalysis\Enums\MissingRequirementType;
use Modules\GapAnalysis\Models\GapAnalysis;
use Modules\GapAnalysis\Models\GapAnalysisItem;
use Modules\RoleProfile\Models\RoleProfile;
use Modules\RoleProfile\Models\RoleProfileCompetency;
use Modules\Twin\Models\TwinStateNode;

class RunGapAnalysisAction
{
    use AsAction;

    public function handle(Person $person, RoleProfile $roleProfile): GapAnalysis
    {
        TwinConsent::assert($person->id, $roleProfile->organization_id);

        return DB::transaction(function () use ($person, $roleProfile) {
            GapAnalysis::query()
                ->whereIn('person_id', $person->groupIds())
                ->where('role_profile_id', $roleProfile->id)
                ->where('status', GapAnalysisStatus::Draft->value)
                ->update(['status' => GapAnalysisStatus::Superseded->value]);

            $analysis = GapAnalysis::create([
                'person_id'       => $person->id,
                'role_profile_id' => $roleProfile->id,
                'analyzed_at'     => now(),
                'status'          => GapAnalysisStatus::Draft->value,
            ]);

            $competencies = RoleProfileCompetency::query()
                ->where('role_profile_id', $roleProfile->id)
                ->where('is_mandatory', true)
                ->whereNotNull('competency_id')
                ->with('competency.versions.proficiencyLevels.criteria')
                ->get();

            foreach ($competencies as $rpc) {
                $this->buildItem($analysis, $person, $rpc);
            }

            ActivityLogger::record('gap_analysis', 'created', $analysis, ['person_id' => $person->id, 'role_profile_id' => $roleProfile->id]);

            return $analysis;
        });
    }

    private function buildItem(GapAnalysis $analysis, Person $person, RoleProfileCompetency $rpc): GapAnalysisItem
    {
        $node = TwinStateNode::query()
            ->whereIn('person_id', $person->groupIds())->official()->consented() // chuỗi của dòng chính là chuỗi chính thức
            ->where('organization_id', $analysis->roleProfile->organization_id)
            ->where('competency_id', $rpc->competency_id)
            ->first();

        $snapshot     = $node?->currentSnapshot;
        $currentLevel = $snapshot?->levelValue(); // 0 = đã chấm, chưa đạt L1

        $category = match (true) {
            $snapshot?->has_invalidated_inputs === true => GapCategory::Expired,
            $currentLevel === null                      => GapCategory::InsufficientData,
            $currentLevel >= $rpc->target_level          => GapCategory::Met,
            $currentLevel >= $rpc->min_level               => GapCategory::NeedsReinforcement,
            default                                         => GapCategory::Unmet,
        };

        $numericGap = $currentLevel !== null ? $rpc->target_level - $currentLevel : null;

        $confidenceStatus = in_array($category, [GapCategory::Met, GapCategory::NeedsReinforcement], true)
            && $snapshot?->confidence_level !== null
            && $snapshot->confidence_level < 3
            ? 'low_confidence'
            : null;

        $item = $analysis->items()->create([
            'role_profile_competency_id' => $rpc->id,
            'current_snapshot_id'        => $snapshot?->id,
            'gap_category'                => $category->value,
            'numeric_gap'                    => $numericGap,
            'confidence_status'                => $confidenceStatus,
        ]);

        if (in_array($category, [GapCategory::NeedsReinforcement, GapCategory::Unmet], true)) {
            $this->attachMissingCriteria($item, $rpc, $currentLevel);
        }

        return $item;
    }

    private function attachMissingCriteria(GapAnalysisItem $item, RoleProfileCompetency $rpc, ?int $currentLevel): void
    {
        $floor = $currentLevel ?? 0;
        $currentVersion = $rpc->competency->versions->firstWhere('status', 'active');

        $entries = ($currentVersion?->proficiencyLevels ?? collect())
            ->filter(fn ($level) => $level->level_value > $floor && $level->level_value <= $rpc->target_level)
            ->flatMap(fn ($level) => $level->criteria->map(fn ($c) => ['criterion' => $c, 'level' => $level]));

        foreach ($entries as $entry) {
            $item->missingRequirements()->create([
                'missing_type' => MissingRequirementType::FailedCriterion->value,
                'criterion_id' => $entry['criterion']->id,
                'description'  => 'Chưa đạt tiêu chí ' . $entry['level']->level_code . ': ' . $entry['criterion']->description,
            ]);
        }
    }
}
