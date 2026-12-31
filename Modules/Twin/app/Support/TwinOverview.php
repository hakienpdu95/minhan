<?php

namespace Modules\Twin\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as Profiles;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Modules\Appraisal\Models\AppraisalAssignment;
use Modules\GapAnalysis\Enums\GapCategory;
use Modules\RoleProfile\Enums\RoleProfileStatus;
use Modules\RoleProfile\Models\RoleProfile;
use Modules\RoleProfile\Models\RoleProfileCompetency;
use Modules\Twin\Models\TwinSnapshot;
use Modules\Twin\Models\TwinStateNode;

/**
 * Bản sao số nhìn theo từng người ở từng đơn vị: đang có gì, vị trí cần gì, còn thiếu gì. Yêu cầu lấy theo hồ sơ vị trí của lần phân công
 * đánh giá gần nhất, cùng cách với báo cáo khoảng cách (ResolvePersonRoleProfileHandler). Quyền và đồng ý do truy vấn đưa vào quyết định.
 */
final class TwinOverview
{
    /** Mỗi người thuộc đúng một nhóm, xét theo thứ tự này: tên nhóm, giải thích. */
    public const GROUPS = [
        'gap'     => ['Còn thiếu so với yêu cầu', 'Có năng lực dưới cấp vị trí cần'],
        'unclear' => ['Chưa kết luận được', 'Có năng lực chưa có kết quả hoặc phải chấm lại'],
        'met'     => ['Đáp ứng đủ yêu cầu', 'Mọi năng lực vị trí cần đều đạt'],
    ];

    /**
     * @param  Builder<TwinStateNode>  $nodes
     * @return Collection<int, object> mỗi phần tử là một người ở một đơn vị, người cần chú ý đứng trước
     */
    public static function people(Builder $nodes): Collection
    {
        $rows = $nodes->toBase()
            ->join('persons as holder', 'holder.id', '=', 'twin_state_nodes.person_id')
            ->leftJoin('persons as root', 'root.id', '=', 'holder.merged_into_person_id')
            ->join('organizations as unit', 'unit.id', '=', 'twin_state_nodes.organization_id')
            ->join('competencies as c', 'c.id', '=', 'twin_state_nodes.competency_id')
            ->leftJoin('twin_snapshots as cur', 'cur.id', '=', 'twin_state_nodes.current_snapshot_id')
            ->leftJoin('proficiency_levels as cur_level', 'cur_level.id', '=', 'cur.proficiency_level_id')
            ->leftJoin('twin_snapshots as prev', 'prev.id', '=', 'cur.predecessor_snapshot_id')
            ->leftJoin('proficiency_levels as prev_level', 'prev_level.id', '=', 'prev.proficiency_level_id')
            ->orderBy('c.name')
            ->select(['twin_state_nodes.id', 'twin_state_nodes.organization_id', 'twin_state_nodes.competency_id', 'unit.name as organization', 'c.name as competency',
                'cur.numeric_score', 'cur.confidence_level', 'cur.has_invalidated_inputs', 'cur.created_at', 'cur_level.level_value',
                'prev.id as prev_id', 'prev.numeric_score as prev_score', 'prev_level.level_value as prev_value'])
            ->selectRaw('COALESCE(root.id, holder.id) as person_id, COALESCE(root.full_name, holder.full_name) as person')
            ->get();
        $profiles = self::profiles($rows->pluck('organization_id')->unique()->all());

        return $rows->groupBy(fn ($row) => $row->person_id . '|' . $row->organization_id)
            ->map(fn (Collection $own, string $key) => self::person($own, $profiles[$key] ?? null))
            ->sortBy(fn (object $p) => [array_search($p->group, array_keys(self::GROUPS), true), $p->name])->values();
    }

    private static function person(Collection $rows, ?RoleProfile $profile): object
    {
        // Chỉ so năng lực bắt buộc, như báo cáo khoảng cách.
        $required = ($profile?->competencies ?? collect())->where('is_mandatory', true)->whereNotNull('competency_id')->toBase()->keyBy('competency_id');
        $items    = $rows->map(fn (object $row) => self::item($row, $required->get($row->competency_id)));
        $missing  = $required->except($rows->pluck('competency_id')->all())->map(fn (RoleProfileCompetency $need) => (object) [
            'nodeId' => null, 'competencyId' => $need->competency_id, 'name' => $need->competency?->name ?? $need->competency_label, 'level' => null, 'label' => 'Chưa có kết quả', 'target' => $need->target_level,
            'category' => null, 'confidence' => null, 'previous' => null, 'updatedAt' => null,
        ])->values();
        $compared = $items->whereNotNull('target');
        $gaps     = $compared->whereIn('category', [GapCategory::Unmet, GapCategory::NeedsReinforcement])->sortBy(fn (object $i) => $i->level - $i->target)->values();
        $unclear  = $items->whereIn('category', [GapCategory::Expired, GapCategory::InsufficientData])->values()->concat($missing);

        return (object) [
            'id' => $rows[0]->person_id, 'name' => $rows[0]->person, 'organizationId' => $rows[0]->organization_id, 'organization' => $rows[0]->organization,
            'position' => $profile?->positionName(), 'items' => $items->concat($missing), 'gaps' => $gaps, 'unclear' => $unclear,
            'met' => $compared->where('category', GapCategory::Met)->count(), 'required' => $compared->count() + $missing->count(), 'updatedAt' => $items->max('updatedAt'),
            'group' => match (true) {
                $gaps->isNotEmpty()                                => 'gap',
                $unclear->isNotEmpty() || $compared->isEmpty() => 'unclear',
                default                                            => 'met',
            },
            // Mở vào đúng chỗ cần xem trước.
            'firstNodeId' => ($gaps->first() ?? $unclear->whereNotNull('nodeId')->first() ?? $items->first())->nodeId,
        ];
    }

    private static function item(object $row, ?RoleProfileCompetency $need): object
    {
        $level = TwinSnapshot::levelOf($row->level_value, $row->numeric_score);

        return (object) [
            'nodeId' => $row->id, 'competencyId' => $row->competency_id, 'name' => $row->competency, 'level' => $level, 'label' => self::levelLabel($level), 'target' => $need?->target_level,
            'category' => match (true) {
                $need !== null                       => GapCategory::classify((bool) $row->has_invalidated_inputs, $level, $need->min_level, $need->target_level),
                (bool) $row->has_invalidated_inputs => GapCategory::Expired,
                $level === null                      => GapCategory::InsufficientData,
                default                              => null, // có kết quả nhưng vị trí không bắt buộc năng lực này
            },
            'confidence' => $row->confidence_level, 'updatedAt' => $row->created_at ? Carbon::parse($row->created_at) : null,
            'previous' => $row->prev_id === null ? null : self::levelLabel(TwinSnapshot::levelOf($row->prev_value, $row->prev_score)),
        ];
    }

    public static function levelLabel(?int $level): string
    {
        return match ($level) {
            null    => 'Chưa đủ dữ liệu',
            0       => 'Chưa đạt L1',
            default => "L{$level}",
        };
    }

    public static function confidenceLabel(?int $confidence): string
    {
        return [1 => 'Thấp', 2 => 'Trung bình', 3 => 'Cao'][$confidence] ?? 'Chưa có';
    }

    /** @param  list<string>  $organizationIds  @return Collection<string, RoleProfile> hồ sơ vị trí theo "người|đơn vị" */
    private static function profiles(array $organizationIds): Collection
    {
        $latest = AppraisalAssignment::query()->toBase()
            ->join('appraisal_cycles as cycle', 'cycle.id', '=', 'appraisal_assignments.cycle_id')->whereNull('cycle.deleted_at')->whereIn('cycle.organization_id', $organizationIds)
            ->join('persons as p', 'p.id', '=', 'appraisal_assignments.subject_person_id')
            ->orderBy('appraisal_assignments.created_at')
            ->selectRaw("CONCAT(COALESCE(p.merged_into_person_id, p.id), '|', cycle.organization_id) as owner, appraisal_assignments.role_profile_id")
            ->pluck('role_profile_id', 'owner'); // trùng khóa thì dòng sau, tức lần mới nhất, thắng
        $with     = ['jobPosition', 'competencies.competency'];
        $profiles = RoleProfile::with($with)->findMany($latest->unique()->values())->keyBy('id');
        $current  = self::replacements($profiles->where('status', RoleProfileStatus::Retired), $with);

        return $latest->map(fn (string $id) => $current[$id] ?? $profiles->get($id))->filter();
    }

    /** Bản đã thu hồi thì so theo bản đang hiệu lực của cùng vị trí, đơn vị. @return Collection<string, ?RoleProfile> */
    private static function replacements(Profiles $retired, array $with): Collection
    {
        $active = $retired->isEmpty() ? collect() : RoleProfile::with($with)->where('status', RoleProfileStatus::Active)->whereIn('job_position_id', $retired->pluck('job_position_id'))->orderBy('effective_from')->get();

        return $retired->mapWithKeys(fn (RoleProfile $old) => [$old->id => $active->last(fn (RoleProfile $p) => $p->job_position_id === $old->job_position_id && $p->organization_id === $old->organization_id)])->filter();
    }
}
