<?php

namespace App\Http\Controllers\Backend;

use App\Enums\PermissionEnum;
use App\Http\Controllers\Controller;
use App\Models\Indicator;
use App\Models\LaborProfile;
use App\Services\IndicatorBoard;
use App\Services\IndicatorRecorder;
use App\Services\SupplyDemandReport;
use App\Shared\Tenancy\TenantContext;
use App\Support\AreaScope;
use App\Support\ConfirmationTally;
use App\Support\SharedFigures;
use App\Support\CurrentPeriod;
use App\Support\IndicatorFormulas;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Modules\GapAnalysis\Services\GapSummaryTable;

/** Các chỉ số theo dõi của một kỳ. Cấp trên xem số của mọi đơn vị đã ẩn nhóm ít người; đơn vị xem số thật của chính mình. */
class IndicatorController extends Controller
{
    public function index(Request $request, IndicatorBoard $board, SupplyDemandReport $report): View
    {
        abort_unless(AreaScope::seesIndicators($request->user()), 403);
        $request->validate(['period' => ['nullable', 'uuid']]);
        $period = CurrentPeriod::get();
        $user   = $request->user();
        $own    = TenantContext::isSet() && GapSummaryTable::seesRealNumbers($user, TenantContext::getOrganizationId());

        $sees   = $period && AreaScope::seesSystemIndicators($user);

        ['data' => $system, 'at' => $at] = $sees ? SharedFigures::remember('chi-so', $period, fn () => ['items' => $board->system($period),
            // Cùng một câu với trang Cung – cầu, để thấy chỉ số đang tính trên bao nhiêu hồ sơ và còn bao nhiêu hồ sơ chờ.
            'tally' => ConfirmationTally::published($period, $report->forPeriod($period, null), null)]) : ['data' => null, 'at' => null];

        return view('backend.indicators.index', [
            'period'       => $period,
            'periods'      => CurrentPeriod::all(),
            'system'       => $system['items'] ?? null,
            'systemTally'  => SharedFigures::stamp($system['tally'] ?? null, $at),
            'organization' => $period && $own ? $board->organization($period, TenantContext::getOrganizationId()) : null,
            'ownTally'     => $period && $own ? ConfirmationTally::of(LaborProfile::visibleTo(TenantContext::getOrganizationId()), $period)->sentence() : null,
            'approvals'    => $user->can(PermissionEnum::INDICATOR_APPROVE->value) ? Indicator::with('formulaApprover:id,name')->whereIn('code', IndicatorFormulas::codes())->orderBy('code')->get() : null,
        ]);
    }

    public function approve(Request $request, Indicator $indicator, IndicatorRecorder $recorder): RedirectResponse
    {
        $data = $request->validate(['approval_ref' => ['required', 'string', 'max:255']], ['approval_ref.*' => 'Ghi số và ngày văn bản phê duyệt, tối đa 255 ký tự.']);
        try {
            $recorder->approve($indicator, $data['approval_ref'], $request->user());
        } catch (DomainException $e) {
            return back()->withErrors($e->getMessage());
        }

        return back()->with('success', "Đã ghi nhận phê duyệt công thức {$indicator->code}. Áp dụng cho các kỳ chốt từ lúc này.");
    }
}
