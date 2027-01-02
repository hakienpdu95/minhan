<?php

namespace App\Http\Controllers\Backend;

use App\Http\Controllers\Controller;
use App\Services\ExecutiveOverview;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Trang điều hành cho lãnh đạo Sở và tỉnh: số tổng hợp toàn tỉnh, chỉ đọc, không nêu tên tổ chức hay người lao động. */
class ExecutiveDashboardController extends Controller
{
    public function __invoke(Request $request, ExecutiveOverview $overview): View
    {
        $id      = $request->validate(['period' => ['nullable', 'uuid']])['period'] ?? null;
        $periods = $overview->periods();
        $period  = $id ? $periods->firstWhere('id', $id) ?? abort(404) : $periods->first();

        return view('backend.executive-dashboard.index', [
            'periods' => $periods,
            'period'  => $period,
            'data'    => $period ? $overview->shared($period, $periods) : null,
        ]);
    }
}
