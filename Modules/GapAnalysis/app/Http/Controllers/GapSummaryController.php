<?php

namespace Modules\GapAnalysis\Http\Controllers;

use App\Enums\PermissionEnum as P;
use App\Http\Controllers\Controller;
use App\Services\UpskillingOrders;
use App\Support\AreaScope;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Modules\GapAnalysis\Models\GapSummary;
use Modules\GapAnalysis\Services\GapSummaryBuilder;
use Modules\GapAnalysis\Services\GapSummaryTable;
use Modules\RoleProfile\Enums\RoleProfileStatus;
use Modules\RoleProfile\Models\RoleProfile;

/** Tổng hợp khoảng cách theo vị trí trong đơn vị. Đơn vị xem số thật của mình; quản trị cao nhất chỉ xem bản đã ẩn ô ít người, đã chốt. */
class GapSummaryController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $all  = AreaScope::allOrganizations($user);
        $own  = $all ? null : (string) $user->current_organization_id;
        abort_unless($all || GapSummaryTable::seesRealNumbers($user, $own), 403);

        return view('gapanalysis::summaries.index', [
            'all'       => $all,
            'summaries' => GapSummary::when($all, fn ($q) => $q->where('status', GapSummary::FINALIZED), fn ($q) => $q->where('organization_id', $own))
                ->with(['organization:id,name', 'jobPosition:id,name', 'creator:id,name', 'finalizer:id,name'])->latest()->orderByDesc('version_no')->paginate(25),
            'positions' => $all ? collect() : RoleProfile::where('organization_id', $own)->where('status', RoleProfileStatus::Active)->with('jobPosition:id,name,code')->get()->pluck('jobPosition')->filter()->unique('id')->sortBy('name'),
        ]);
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
