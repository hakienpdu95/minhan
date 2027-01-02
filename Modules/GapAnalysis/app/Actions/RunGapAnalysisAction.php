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
use Modules\GapAnalysis\Models\GapMissingRequirement;
use Modules\RoleProfile\Models\RoleProfile;
use Modules\RoleProfile\Models\RoleProfileCompetency;
use Modules\Twin\Models\TwinSnapshot;
use Modules\Twin\Models\TwinStateNode;

class RunGapAnalysisAction
{
    use AsAction;

    /** @param  array|null  $inputs  kết quả của prepare(), truyền vào khi chạy cho nhiều người cùng vị trí để không đọc lại từng người */
    public function handle(Person $person, RoleProfile $roleProfile, ?array $inputs = null): GapAnalysis
    {
        TwinConsent::assert($person->id, $roleProfile->organization_id);

        return DB::transaction(function () use ($person, $roleProfile, $inputs) {
            $inputs ??= self::prepare(collect([$person]), $roleProfile);
            $group    = $inputs['groups'][$person->id];
            // Tìm trước rồi sửa theo khóa chính: UPDATE theo điều kiện mà không khớp dòng nào vẫn khóa khoảng trống trong chỉ mục, làm các đơn vị
            // lập bản tổng hợp cùng lúc chặn chéo nhau. Hai lượt của cùng vị trí đã xếp hàng ở GapSummaryBuilder::lock().
            $old = GapAnalysis::query()->whereIn('person_id', $group)->where('role_profile_id', $roleProfile->id)->where('status', GapAnalysisStatus::Draft->value)->pluck('id');
            $old->isEmpty() || GapAnalysis::whereKey($old)->update(['status' => GapAnalysisStatus::Superseded->value]);

            $analysis = GapAnalysis::create([
                'person_id'       => $person->id,
                'role_profile_id' => $roleProfile->id,
                'analyzed_at'     => now(),
                'status'          => GapAnalysisStatus::Draft->value,
            ]);

            $missing = [];
            $items   = $inputs['needs']->map(function (RoleProfileCompetency $rpc) use ($analysis, $group, $inputs, &$missing) {
                $nodes    = $inputs['nodes'][$rpc->competency_id] ?? collect();
                $snapshot = $nodes->first(fn (TwinStateNode $node) => in_array($node->person_id, $group, true))?->currentSnapshot; // chuỗi của dòng chính là chuỗi chính thức
                $item     = $this->item($analysis, $rpc, $snapshot);
                if (in_array($item->gap_category, [GapCategory::NeedsReinforcement, GapCategory::Unmet], true)) {
                    array_push($missing, ...$this->missingCriteria($item, $rpc, $snapshot?->levelValue()));
                }

                return $item;
            });
            // Mỗi bảng một câu ghi: một người có thể có hàng chục tiêu chí chưa đạt.
            GapAnalysisItem::query()->insert($items->map->getAttributes()->all());
            $missing === [] || GapMissingRequirement::query()->insert($missing);

            ActivityLogger::record('gap_analysis', 'created', $analysis, ['person_id' => $person->id, 'role_profile_id' => $roleProfile->id]);

            return $analysis->setRelation('items', $items->each(fn (GapAnalysisItem $item) => $item->exists = true)->values());
        });
    }

    /**
     * Mọi thứ cần đọc cho một nhóm người của cùng một hồ sơ vị trí.
     *
     * @param  Collection<int, Person>  $people
     * @return array{needs: Collection, groups: array<string, list<string>>, nodes: Collection} nodes: năng lực => các nút Bản sao số
     */
    public static function prepare(Collection $people, RoleProfile $roleProfile): array
    {
        $roots  = $people->mapWithKeys(fn (Person $person) => [$person->id => $person->merged_into_person_id ?? $person->id]);
        $merged = Person::whereIn('merged_into_person_id', $roots->unique()->values())->orderBy('id')->get(['id', 'merged_into_person_id'])->groupBy('merged_into_person_id');
        $groups = $roots->map(fn (string $root) => [$root, ...($merged[$root] ?? collect())->pluck('id')->all()])->all();
        $needs  = RoleProfileCompetency::query()->where('role_profile_id', $roleProfile->id)->where('is_mandatory', true)->whereNotNull('competency_id')
            ->with('competency.versions.proficiencyLevels.criteria')->get();

        return ['needs' => $needs, 'groups' => $groups, 'nodes' => TwinStateNode::query()->whereIn('person_id', array_merge(...array_values($groups)))->official()->consented()
            ->where('organization_id', $roleProfile->organization_id)->whereIn('competency_id', $needs->pluck('competency_id'))->with('currentSnapshot.proficiencyLevel')->get()->groupBy('competency_id')];
    }

    private function item(GapAnalysis $analysis, RoleProfileCompetency $rpc, ?TwinSnapshot $snapshot): GapAnalysisItem
    {
        $level    = $snapshot?->levelValue(); // 0 = đã chấm, chưa đạt L1
        $category = GapCategory::classify($snapshot?->has_invalidated_inputs === true, $level, $rpc->min_level, $rpc->target_level);
        $unsure   = in_array($category, [GapCategory::Met, GapCategory::NeedsReinforcement], true) && $snapshot?->confidence_level !== null && $snapshot->confidence_level < 3;

        return (new GapAnalysisItem)->forceFill([
            'id'                         => (string) Str::uuid7(),
            'gap_analysis_id'            => $analysis->id,
            'role_profile_competency_id' => $rpc->id,
            'current_snapshot_id'        => $snapshot?->id,
            'gap_category'               => $category,
            'numeric_gap'                => $level !== null ? $rpc->target_level - $level : null,
            'confidence_status'          => $unsure ? 'low_confidence' : null,
            'created_at'                 => now(),
            'updated_at'                 => now(),
        ])->setRelation('currentSnapshot', $snapshot);
    }

    /** @return list<array<string, mixed>> */
    private function missingCriteria(GapAnalysisItem $item, RoleProfileCompetency $rpc, ?int $currentLevel): array
    {
        $floor = $currentLevel ?? 0;

        return ($rpc->competency->versions->firstWhere('status', 'active')?->proficiencyLevels ?? collect())
            ->filter(fn ($level) => $level->level_value > $floor && $level->level_value <= $rpc->target_level)
            ->flatMap(fn ($level) => $level->criteria->map(fn ($criterion) => [
                'id'                   => (string) Str::uuid7(),
                'gap_analysis_item_id' => $item->id,
                'missing_type'         => MissingRequirementType::FailedCriterion->value,
                'criterion_id'         => $criterion->id,
                'description'          => 'Chưa đạt tiêu chí ' . $level->level_code . ': ' . $criterion->description,
                'created_at'           => now(),
                'updated_at'           => now(),
            ]))->values()->all();
    }
}
