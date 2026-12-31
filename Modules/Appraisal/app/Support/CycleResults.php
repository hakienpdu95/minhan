<?php

namespace Modules\Appraisal\Support;

use App\Models\Person;
use App\Models\User;
use Illuminate\Support\Collection;
use Modules\Appraisal\Models\AppraisalAssignment;
use Modules\Appraisal\Models\AppraisalCycle;
use Modules\Twin\Models\TwinStateNode;
use Modules\Twin\Support\TwinOverview;

/** Đầu ra của một đợt: Bản sao số của những người trong đợt, so với yêu cầu vị trí. Chỉ người còn đồng ý. */
final class CycleResults
{
    /** Danh sách Bản sao số đã lọc theo đợt; null nếu người dùng không có quyền ở trang đó. */
    public static function link(AppraisalCycle $cycle, ?User $user): ?string
    {
        return $user?->can('viewAny', TwinStateNode::class) ? route('backend.twin.nodes.index', ['cycle' => $cycle->id]) : null;
    }

    /** @return array<string, object> phần tử của TwinOverview::people() theo mã người trong phân công; không có kết quả thì không có dòng */
    public static function byPerson(AppraisalCycle $cycle): array
    {
        $people = TwinOverview::people(TwinStateNode::query()->official()->consented()->whereNotNull('twin_state_nodes.current_snapshot_id')
            ->where('twin_state_nodes.organization_id', $cycle->organization_id)->whereIn('twin_state_nodes.person_id', $cycle->personIds()))->keyBy('id');

        return Person::whereIn('id', $cycle->assignments->pluck('subject_person_id'))->get(['id', 'merged_into_person_id'])
            ->mapWithKeys(fn (Person $p) => [$p->id => $people->get($p->merged_into_person_id ?? $p->id)])->filter()->all();
    }

    /**
     * Người có phiếu đã chốt trong từng đợt, kèm Bản sao số hiện tại của họ. Người mới được giao mà chỉ có kết quả của đợt khác thì không tính.
     *
     * @param  iterable<AppraisalCycle>  $cycles
     * @return Collection<string, Collection<int, object>> theo mã đợt; phần tử là của TwinOverview::people()
     */
    public static function scoredIn(iterable $cycles): Collection
    {
        $cycles = collect($cycles)->keyBy('id');
        $pairs  = AppraisalAssignment::query()->scored()->whereIn('cycle_id', $cycles->keys())->join('persons as p', 'p.id', '=', 'appraisal_assignments.subject_person_id')->toBase()
            ->selectRaw('DISTINCT appraisal_assignments.cycle_id, COALESCE(p.merged_into_person_id, p.id) as person_id')->get();
        // Một truy vấn cho mỗi đơn vị, dù trang có bao nhiêu đợt.
        $people = $pairs->groupBy(fn ($pair) => $cycles[$pair->cycle_id]->organization_id)->map(fn (Collection $own, string $unit) => TwinOverview::people(TwinStateNode::query()->official()->consented()
            ->whereNotNull('twin_state_nodes.current_snapshot_id')->where('twin_state_nodes.organization_id', $unit)
            ->whereIn('twin_state_nodes.person_id', Person::whereIn('id', $own->pluck('person_id')->unique())->orWhereIn('merged_into_person_id', $own->pluck('person_id')->unique())->select('id')))->keyBy('id'));

        return $pairs->groupBy('cycle_id')->map(fn (Collection $own, string $id) => $own->map(fn ($pair) => $people[$cycles[$id]->organization_id]->get($pair->person_id))->filter()->values());
    }
}
