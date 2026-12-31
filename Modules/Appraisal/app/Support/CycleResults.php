<?php

namespace Modules\Appraisal\Support;

use App\Models\Person;
use App\Models\User;
use Illuminate\Support\Carbon;
use Modules\Appraisal\Models\AppraisalCycle;
use Modules\GapAnalysis\Models\GapAnalysis;
use Modules\GapAnalysis\Queries\ListGapAnalysesHandler;
use Modules\GapAnalysis\Queries\ListGapAnalysesQuery;
use Modules\Twin\Models\TwinStateNode;

/** Đầu ra của một đợt: mỗi người đã có bao nhiêu năng lực trong Bản sao số, và báo cáo khoảng cách nào. Chỉ người còn đồng ý. */
final class CycleResults
{
    /** Đường dẫn tới danh sách đã lọc theo đợt; null nếu người dùng không có quyền ở trang đó. @return array{twin: ?string, gap: ?string} */
    public static function links(AppraisalCycle $cycle, ?User $user): array
    {
        return [
            'twin' => $user?->can('viewAny', TwinStateNode::class) ? route('backend.twin.nodes.index', ['cycle' => $cycle->id]) : null,
            'gap'  => $user?->can('gap_dev.manage') ? route('backend.gap-analyses.index', ['cycle' => $cycle->id]) : null,
        ];
    }

    /** @return array<string, array{competencies: int, analysis: ?GapAnalysis, outdated: bool}> theo mã người trong phân công; không có kết quả thì không có dòng */
    public static function byPerson(AppraisalCycle $cycle): array
    {
        $roots = Person::whereIn('id', $cycle->personIds())->get(['id', 'merged_into_person_id'])->mapWithKeys(fn (Person $p) => [$p->id => $p->merged_into_person_id ?? $p->id]);
        $nodes = TwinStateNode::query()->official()->consented()->where('twin_state_nodes.organization_id', $cycle->organization_id)
            ->whereIn('twin_state_nodes.person_id', $roots->keys())->whereNotNull('current_snapshot_id')->with('currentSnapshot')->get()->groupBy(fn (TwinStateNode $n) => $roots[$n->person_id]);
        $analyses = app(ListGapAnalysesHandler::class)->handle(new ListGapAnalysesQuery($cycle->organization_id, personIds: $roots->keys()->all()))
            ->groupBy(fn (GapAnalysis $a) => $roots[$a->person_id])->map->first(); // đã xếp mới nhất trước

        return $cycle->assignments->pluck('subject_person_id')->unique()->filter(fn (string $id) => $nodes->has($roots[$id]))->mapWithKeys(function (string $id) use ($roots, $nodes, $analyses) {
            $analysis = $analyses->get($roots[$id]);
            $latest   = $nodes[$roots[$id]]->max(fn (TwinStateNode $n) => $n->currentSnapshot?->created_at);

            return [$id => ['competencies' => $nodes[$roots[$id]]->count(), 'analysis' => $analysis, 'outdated' => $analysis !== null && $latest instanceof Carbon && $latest->gt($analysis->analyzed_at)]];
        })->all();
    }
}
