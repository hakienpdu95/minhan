<?php

namespace App\Http\Controllers\Backend;

use App\Enums\ReportingPeriodStatus;
use App\Http\Controllers\Controller;
use App\Models\ReportingPeriod;
use App\Services\CollectionProgress;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Theo dõi xã và tổ chức nào chưa nộp số liệu của kỳ, để đôn đốc. Chỉ đọc. */
class CollectionProgressController extends Controller
{
    private const PER_PAGE = 50;

    public function __invoke(Request $request, CollectionProgress $progress): View
    {
        $filters = $request->validate([
            'period' => ['nullable', 'uuid'],
            'stream' => ['nullable', Rule::in(['wards', 'demands', 'training'])],
            'state'  => ['nullable', Rule::in([CollectionProgress::MISSING, CollectionProgress::PENDING, CollectionProgress::DONE])],
            'page'   => ['nullable', 'integer', 'min:1'],
        ]);
        $periods = ReportingPeriod::orderByDesc('starts_on')->get();
        $period  = ($filters['period'] ?? null)
            ? $periods->firstWhere('id', $filters['period']) ?? abort(404)
            : $periods->firstWhere('status', ReportingPeriodStatus::Draft) ?? $periods->first();
        $stream  = $filters['stream'] ?? 'wards';
        $state   = $filters['state'] ?? null;
        $streams = $period ? ['wards' => $progress->wards($period), 'demands' => $progress->demands($period), 'training' => $progress->training($period)] : [];
        $rows    = collect($streams[$stream] ?? [])->when($state, fn ($all) => $all->where('state', $state))->values();
        $page    = (int) ($filters['page'] ?? 1);

        return view('backend.collection-progress.index', [
            'periods' => $periods,
            'period'  => $period,
            'stream'  => $stream,
            'state'   => $state,
            'counts'  => array_map(fn ($all) => ['total' => $all->count()] + $all->countBy('state')->all(), $streams),
            'rows'    => new LengthAwarePaginator($rows->forPage($page, self::PER_PAGE), $rows->count(), self::PER_PAGE, $page, ['path' => $request->url(), 'query' => $request->except('page')]),
        ]);
    }
}
