<?php

namespace Modules\Appraisal\Support;

use App\Models\Person;
use App\Models\User;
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
}
