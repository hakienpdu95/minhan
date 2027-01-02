<?php

namespace App\Http\Controllers\Backend;

use App\Enums\PermissionEnum;
use App\Http\Controllers\Controller;
use App\Services\SupplyDemandReport;
use App\Shared\Tenancy\TenantContext;
use App\Support\AreaScope;
use App\Support\ConfirmationTally;
use App\Support\SharedFigures;
use App\Support\CurrentPeriod;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SupplyDemandController extends Controller
{
    public function __invoke(Request $request, SupplyDemandReport $report): View
    {
        $request->validate(['period' => ['nullable', 'uuid']]);
        $period = CurrentPeriod::get();

        // Có quyền thống kê thì xem toàn tỉnh; chỉ có quyền xem hồ sơ thì xem số của tổ chức mình.
        $user     = $request->user();
        $province = $user->hasRole('super-admin') || $user->checkPermissionTo(PermissionEnum::LABOR_STATISTICS->value);
        // Bảng này chưa tách theo xã, nên cán bộ xã không xem số của cả tổ chức.
        abort_if(! $province && AreaScope::for($user)->wardCodes !== null, 403, 'Bảng cung – cầu chưa có số riêng theo xã.');
        abort_unless($province || TenantContext::isSet(), 403, 'Tài khoản chưa thuộc tổ chức nào.');

        $organizationId = $province ? null : TenantContext::getOrganizationId();
        $build          = function () use ($report, $period, $organizationId) {
            $figures = $report->forPeriod($period, $organizationId);

            return ['report' => $figures, 'tally' => ConfirmationTally::published($period, $figures, $organizationId)];
        };
        ['data' => $shown, 'at' => $at] = match (true) {
            $period === null => ['data' => null, 'at' => null],
            $province        => SharedFigures::remember('cung-cau', $period, $build),
            default          => ['data' => $build(), 'at' => null], // số của chính đơn vị luôn là số mới nhất
        };

        return view('backend.supply-demand.index', [
            'period'   => $period,
            'province' => $province,
            'report'   => $shown['report'] ?? null,
            'tally'    => SharedFigures::stamp($shown['tally'] ?? null, $at),
        ]);
    }
}
