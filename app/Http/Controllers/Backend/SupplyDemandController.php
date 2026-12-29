<?php

namespace App\Http\Controllers\Backend;

use App\Enums\PermissionEnum;
use App\Http\Controllers\Controller;
use App\Models\ReportingPeriod;
use App\Services\SupplyDemandReport;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SupplyDemandController extends Controller
{
    public function __invoke(Request $request, SupplyDemandReport $report): View
    {
        $id      = $request->validate(['period' => ['nullable', 'uuid']])['period'] ?? null;
        $periods = ReportingPeriod::orderByDesc('starts_on')->get();
        $period  = $id ? $periods->firstWhere('id', $id) ?? abort(404) : $periods->first();

        // Có quyền thống kê thì xem toàn tỉnh; chỉ có quyền xem hồ sơ thì xem số của tổ chức mình.
        $user     = $request->user();
        $province = $user->hasRole('super-admin') || $user->checkPermissionTo(PermissionEnum::LABOR_STATISTICS->value);
        abort_unless($province || TenantContext::isSet(), 403, 'Tài khoản chưa thuộc tổ chức nào.');

        return view('backend.supply-demand.index', [
            'periods'  => $periods,
            'period'   => $period,
            'province' => $province,
            'report'   => $period ? $report->forPeriod($period, $province ? null : TenantContext::getOrganizationId()) : null,
        ]);
    }
}
