<?php

namespace App\Http\Controllers\Backend;

use App\Http\Controllers\Backend\Concerns\ListsRecords;
use App\Http\Controllers\Controller;
use App\Services\CollectionProgress;
use App\Support\CurrentPeriod;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Theo dõi xã và tổ chức nào chưa nộp số liệu của kỳ, để đôn đốc. Chỉ đọc. */
class CollectionProgressController extends Controller
{
    use ListsRecords;

    public function __invoke(Request $request, CollectionProgress $progress): View
    {
        $filters = $request->validate([
            'period' => ['nullable', 'uuid'],
            'stream' => ['nullable', Rule::in(['wards', 'demands', 'training'])],
            'state'  => ['nullable', Rule::in([CollectionProgress::MISSING, CollectionProgress::PENDING, CollectionProgress::DONE])],
            'page'   => ['nullable', 'integer', 'min:1'],
        ]);
        $period  = CurrentPeriod::get();
        $stream  = $filters['stream'] ?? 'wards';
        $state   = $filters['state'] ?? null;
        $streams = $period ? ['wards' => $progress->wards($period), 'demands' => $progress->demands($period), 'training' => $progress->training($period)] : [];
        $rows    = collect($streams[$stream] ?? [])->when($state, fn ($all) => $all->where('state', $state))
            ->when($this->term(), fn ($all, $term) => $all->filter(fn ($row) => str_contains(Str::lower(Str::ascii($row['name'])), Str::lower(Str::ascii(stripslashes(trim($term, '%')))))))->values();
        $size    = $this->perPage(50);
        $page    = (int) ($filters['page'] ?? 1);

        return view('backend.collection-progress.index', [
            'period'  => $period,
            'stream'  => $stream,
            'state'   => $state,
            'counts'  => array_map(fn ($all) => ['total' => $all->count()] + $all->countBy('state')->all(), $streams),
            'rows'    => new LengthAwarePaginator($rows->forPage($page, $size), $rows->count(), $size, $page, ['path' => $request->url(), 'query' => $request->except('page')]),
        ]);
    }
}
