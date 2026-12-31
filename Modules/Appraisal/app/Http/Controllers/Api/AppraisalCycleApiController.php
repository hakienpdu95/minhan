<?php

namespace Modules\Appraisal\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\AreaScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Modules\Appraisal\Enums\AppraisalCycleStatus;
use Modules\Appraisal\Models\AppraisalCycle;
use Modules\Appraisal\Support\CycleProgress;
use Modules\Appraisal\Support\CycleResults;

/** Dữ liệu cho bảng đợt đánh giá: một trang mỗi lần, đếm và lọc trong CSDL. */
class AppraisalCycleApiController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', AppraisalCycle::class);
        $input = $request->validate([
            'size'            => ['nullable', 'integer', 'min:5', 'max:100'],
            'q'               => ['nullable', 'string', 'max:200'],
            'year'            => ['nullable', 'integer', 'between:2000,2100'],
            'status'          => ['nullable', Rule::enum(AppraisalCycleStatus::class)],
            'organization_id' => ['nullable', 'uuid'],
            'sort'            => ['nullable', 'array'],
        ]);
        $all  = AreaScope::allOrganizations($request->user());
        $unit = $all ? ($input['organization_id'] ?? null) : (string) $request->user()->organization_id;
        $year = $input['year'] ?? null;

        $base = AppraisalCycle::query()
            ->when($unit !== null, fn ($q) => $q->where('organization_id', $unit))
            ->when(filled($input['q'] ?? null), fn ($q) => $q->where('name', 'like', '%' . addcslashes($input['q'], '%_\\') . '%'))
            ->when($year, fn ($q) => $q->whereBetween('start_date', ["{$year}-01-01", "{$year}-12-31 23:59:59"]));
        $counts = $base->clone()->toBase()->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status');

        $field = $request->input('sort.0.field');
        $dir   = $request->input('sort.0.dir') === 'asc' ? 'asc' : 'desc';
        $page  = $base->when($input['status'] ?? null, fn ($q, $status) => $q->where('status', $status))->with('organization:id,name')
            // Chưa chọn cột sắp xếp thì đợt còn việc đứng trước.
            ->when(in_array($field, ['name', 'start_date'], true), fn ($q) => $q->orderBy($field, $dir), fn ($q) => $q->orderByRaw("CASE status WHEN 'active' THEN 0 WHEN 'planning' THEN 1 ELSE 2 END")->orderByDesc('start_date'))
            ->orderByDesc('id')->paginate((int) ($input['size'] ?? 20));

        $progress = CycleProgress::of($page->items());
        // Số người của một đợt nhỏ gần như là điểm của từng người, nên người xem mọi đơn vị phải mở đợt (và nêu lý do) mới thấy kết quả.
        $results = $all ? collect() : CycleResults::scoredIn($page->items());

        return response()->json([
            'data' => $page->getCollection()->map(function (AppraisalCycle $cycle) use ($all, $progress, $results) {
                $own    = $progress[$cycle->id];
                $people = $results->get($cycle->id);

                return [
                    'id' => $cycle->id, 'name' => $cycle->name, 'organization' => $all ? $cycle->organization->name : null, 'positions' => $own->positions->join(', '),
                    'start_date' => $cycle->start_date->format('d/m/Y'), 'end_date' => $cycle->end_date?->format('d/m/Y'), 'time_left' => $own->timeLeft(),
                    'status' => $cycle->status->value, 'status_label' => $cycle->status->label(), 'status_badge' => $cycle->status->badgeClass(), 'tone' => $own->tone(),
                    'people' => $own->people, 'total' => $own->total, 'completed' => $own->completed, 'waiting' => $own->waiting, 'open' => $own->open, 'overdue' => $own->overdue,
                    'next' => $own->next(), 'retraining' => $cycle->training_order_id !== null,
                    'scored' => $people?->count(), 'lacking' => $people?->where('group', 'gap')->count(),
                    'action' => match (true) {
                        $own->total === 0   => 'Giao việc',
                        $own->waiting > 0   => 'Xem và chốt',
                        $own->isFinished()  => 'Xem kết quả',
                        default             => 'Mở đợt',
                    },
                    'url' => route('backend.appraisal-cycles.edit', $cycle),
                ];
            }),
            'counts' => $counts, 'last_page' => $page->lastPage(), 'last_row' => $page->total(),
        ]);
    }
}
