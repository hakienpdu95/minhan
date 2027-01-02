<?php

namespace Modules\GapAnalysis\Actions;

use App\Models\Person;
use App\Support\TwinConsent;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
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

    /** @param  Collection<int, RoleProfileCompetency>|null  $competencies  kết quả của needs(), truyền vào khi chạy cho nhiều người cùng vị trí để không đọc lại */
    public function handle(Person $person, RoleProfile $roleProfile, ?Collection $competencies = null): GapAnalysis
    {
        TwinConsent::assert($person->id, $roleProfile->organization_id);

        return DB::transaction(function () use ($person, $roleProfile, $competencies) {
            // Tìm trước rồi sửa theo khóa chính: UPDATE theo điều kiện mà không khớp dòng nào vẫn khóa khoảng trống trong chỉ mục, làm các đơn vị
            // lập bản tổng hợp cùng lúc chặn chéo nhau. Hai lượt của cùng vị trí đã xếp hàng ở GapSummaryBuilder::lock().
            $old = GapAnalysis::query()->whereIn('person_id', $person->groupIds())->where('role_profile_id', $roleProfile->id)->where('status', GapAnalysisStatus::Draft->value)->pluck('id');
            $old->isEmpty() || GapAnalysis::whereKey($old)->update(['status' => GapAnalysisStatus::Superseded->value]);

            $analysis = GapAnalysis::create([
                'person_id'       => $person->id,
                'role_profile_id' => $roleProfile->id,
                'analyzed_at'     => now(),
                'status'          => GapAnalysisStatus::Draft->value,
            ]);

            $analysis->setRelation('roleProfile', $roleProfile);

            foreach ($competencies ?? self::needs($roleProfile) as $rpc) {
                $this->buildItem($analysis, $person, $rpc);
            }

            ActivityLogger::record('gap_analysis', 'created', $analysis, ['person_id' => $person->id, 'role_profile_id' => $roleProfile->id]);

            return $analysis;
        });
    }

    /** Năng lực bắt buộc của hồ sơ vị trí, kèm cấp độ và tiêu chí. @return Collection<int, RoleProfileCompetency> */
    public static function needs(RoleProfile $roleProfile): Collection
    {
        return RoleProfileCompetency::query()->where('role_profile_id', $roleProfile->id)->where('is_mandatory', true)->whereNotNull('competency_id')
            ->with('competency.versions.proficiencyLevels.criteria')->get();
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

        $category = GapCategory::classify($snapshot?->has_invalidated_inputs === true, $currentLevel, $rpc->min_level, $rpc->target_level);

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

        // Ghi một câu: mỗi người có thể thiếu hàng chục tiêu chí.
        $item->missingRequirements()->insert($entries->map(fn (array $entry) => [
            'id'                   => (string) Str::uuid7(),
            'gap_analysis_item_id' => $item->id,
            'missing_type'         => MissingRequirementType::FailedCriterion->value,
            'criterion_id'         => $entry['criterion']->id,
            'description'          => 'Chưa đạt tiêu chí ' . $entry['level']->level_code . ': ' . $entry['criterion']->description,
            'created_at'           => now(),
            'updated_at'           => now(),
        ])->values()->all());
    }
}
