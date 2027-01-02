<?php

namespace Modules\GapAnalysis\Http\Controllers;

use App\Enums\PermissionEnum as P;
use App\Http\Controllers\Controller;
use App\Models\Membership;
use App\Services\UpskillingOrders;
use App\Support\AreaScope;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\View\View;
use Modules\GapAnalysis\Models\GapSummary;
use Modules\GapAnalysis\Services\GapSummaryBuilder;
use Modules\GapAnalysis\Services\GapSummaryTable;
use Modules\RoleProfile\Enums\RoleProfileStatus;
use Modules\RoleProfile\Models\JobPosition;
use Modules\RoleProfile\Models\RoleProfile;

/** Tổng hợp khoảng cách theo vị trí trong đơn vị. Đơn vị xem số thật của mình; quản trị cao nhất chỉ xem bản đã ẩn ô ít người, đã chốt. */
class GapSummaryController extends Controller
{
    /** Quản trị cao nhất: bản chốt mới nhất của mỗi đơn vị, vị trí. Đơn vị: mỗi vị trí một dòng kèm việc cần làm. */
    public function index(Request $request, GapSummaryTable $table, UpskillingOrders $orders): View
    {
        $user = $request->user();
        $all  = AreaScope::allOrganizations($user);
        $own  = $all ? null : (string) $user->current_organization_id;
        abort_unless($all || GapSummaryTable::seesRealNumbers($user, $own), 403);

        if ($all) {
            $newer = fn ($q) => $q->from('gap_summaries as newer')->whereColumn('newer.organization_id', 'gap_summaries.organization_id')->whereColumn('newer.job_position_id', 'gap_summaries.job_position_id')
                ->where('newer.status', GapSummary::FINALIZED)->whereColumn('newer.version_no', '>', 'gap_summaries.version_no');

            return view('gapanalysis::summaries.index', ['all' => true, 'summaries' => GapSummary::where('status', GapSummary::FINALIZED)->whereNotExists($newer)
                ->with(['organization:id,name', 'jobPosition:id,name'])->orderByDesc('finalized_at')->orderBy('id')->paginate(25)]);
        }

        return view('gapanalysis::summaries.index', ['all' => false, 'positions' => $this->positions($own, $request, $table, $orders)]);
    }

    /** Vị trí đang hiệu lực hoặc đã từng lập bản tổng hợp, việc cần làm đứng trước. */
    private function positions(string $own, Request $request, GapSummaryTable $table, UpskillingOrders $orders): LengthAwarePaginator
    {
        $active  = RoleProfile::where('organization_id', $own)->where('status', RoleProfileStatus::Active)->with('jobPosition:id,name')->get()->pluck('jobPosition')->filter()->unique('id')->keyBy('id');
        $chains  = GapSummary::where('organization_id', $own)->with('jobPosition:id,name')->orderByDesc('version_no')->get()->groupBy('job_position_id');
        $holders = Membership::where('organization_id', $own)->whereNotNull('position_id')->activeNow()->toBase()->groupBy('position_id')->selectRaw('position_id, COUNT(DISTINCT person_id) people')->pluck('people', 'position_id');
        $rows    = $active->union($chains->map(fn ($chain) => $chain[0]->jobPosition))->map(fn (JobPosition $position) => (object) [
            'position' => $position, 'active' => $active->has($position->id), 'holders' => (int) ($holders[$position->id] ?? 0),
            'draft'    => $chains->get($position->id)?->firstWhere('status', GapSummary::DRAFT), 'current' => $chains->get($position->id)?->firstWhere('status', GapSummary::FINALIZED),
        ])->sortBy(fn (object $row) => [match (true) {
            $row->draft !== null                          => 0,
            $row->current !== null                        => 1,
            $row->holders > 0                             => 2,
            default                                       => 3,
        }, $row->position->name])->values();
        $page = max(1, $request->integer('page', 1));
        $shown = $rows->forPage($page, 25)->values()->each(function (object $row) use ($request, $table, $orders) {
            $row->stale = $row->current ? $orders->staleReason($row->current) : null;
            $row->needs = $row->current ? collect($table->for($row->current, $request->user())['rows'])->filter(fn (array $item) => $item['needs'] > 0)->sortByDesc('needs')->values() : collect();
        });

        return new LengthAwarePaginator($shown, $rows->count(), 25, $page, ['path' => $request->url()]);
    }

    public function show(Request $request, GapSummary $summary, GapSummaryTable $table, UpskillingOrders $orders): View
    {
        $real = $this->authorizeView($request, $summary);
        $summary->load(['organization:id,name', 'jobPosition:id,name', 'framework:id,code,version', 'creator:id,name', 'finalizer:id,name']);
        $published = $real && $summary->isFinalized() && $request->boolean('published');
        $current   = $summary->isCurrent();
        $stale     = $real && $current ? $orders->staleReason($summary) : null;

        return view('gapanalysis::summaries.show', [
            'summary'   => $summary,
            'table'     => $published ? $table->published($summary) : $table->for($summary, $request->user()),
            'real'      => $real,
            'published' => $published,
            'current'   => $current,
            'versions'  => GapSummary::chain($summary->organization_id, $summary->job_position_id)->when(! $real, fn ($q) => $q->where('status', GapSummary::FINALIZED))->orderByDesc('version_no')->get(['id', 'version_no', 'status', 'finalized_at']),
            // Hạn mức là số thật nên chỉ có ở bản số thật.
            'quotas'    => $real && ! $published && $current && $stale === null ? $orders->quotas($summary) : null,
            'stale'     => $stale,
            'draft'     => $stale ? GapSummary::chain($summary->organization_id, $summary->job_position_id)->where('status', GapSummary::DRAFT)->value('id') : null,
            'canOrder'  => $real && $current && $stale === null && $request->user()->can(P::TRAINING_ORDER_PLACE->value),
            'min'       => (int) config('reporting.min_cell_size'),
        ]);
    }

    /** JSON luôn là bản đã ẩn: ô bị ẩn trả null, kể cả với người xem được số thật trên trang. */
    public function api(Request $request, GapSummary $summary, GapSummaryTable $table): JsonResponse
    {
        $this->authorizeView($request, $summary);
        abort_unless($summary->isFinalized(), 404);

        return response()->json(['id' => $summary->id, 'version' => $summary->version_no, 'finalized_at' => $summary->finalized_at->toIso8601String(), 'min_cell_size' => (int) config('reporting.min_cell_size')] + $table->published($summary));
    }

    public function store(Request $request, GapSummaryBuilder $builder): RedirectResponse
    {
        $positionId = $request->validate(['job_position_id' => ['required', 'uuid', 'exists:job_positions,id']], ['job_position_id.*' => 'Chọn vị trí.'])['job_position_id'];
        $own        = (string) $request->user()->current_organization_id;
        abort_unless(GapSummaryTable::seesRealNumbers($request->user(), $own), 403);

        try {
            $summary = $builder->draft($own, $positionId, $request->user());
        } catch (DomainException $e) {
            return back()->withErrors($e->getMessage())->withInput();
        }

        return redirect()->route('backend.gap-summaries.show', $summary)->with('success', 'Đã lập bản nháp. Xem lại rồi chốt.');
    }

    public function finalize(Request $request, GapSummary $summary, GapSummaryBuilder $builder): RedirectResponse
    {
        abort_unless(GapSummaryTable::seesRealNumbers($request->user(), $summary->organization_id), 403);
        try {
            $builder->finalize($summary, $request->user());
        } catch (DomainException $e) {
            return back()->withErrors($e->getMessage());
        }

        return back()->with('success', 'Đã đếm lại và chốt bản tổng hợp.');
    }

    public function destroy(Request $request, GapSummary $summary, GapSummaryBuilder $builder): RedirectResponse
    {
        abort_unless(GapSummaryTable::seesRealNumbers($request->user(), $summary->organization_id), 403);
        try {
            $builder->delete($summary, $request->user());
        } catch (DomainException $e) {
            return back()->withErrors($e->getMessage());
        }

        return redirect()->route('backend.gap-summaries.index')->with('success', 'Đã xóa bản nháp.');
    }

    /** @return bool xem được số thật; không thì chỉ quản trị cao nhất, và chỉ với bản đã chốt */
    private function authorizeView(Request $request, GapSummary $summary): bool
    {
        $real = GapSummaryTable::seesRealNumbers($request->user(), $summary->organization_id);
        abort_unless($real || (AreaScope::allOrganizations($request->user()) && $summary->isFinalized()), 404);

        return $real;
    }
}
