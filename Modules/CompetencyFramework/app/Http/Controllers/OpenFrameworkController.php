<?php

namespace Modules\CompetencyFramework\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Modules\CompetencyFramework\Models\CompetencyFramework;
use Modules\CompetencyFramework\Services\FrameworkContent;
use Modules\CompetencyFramework\Services\FrameworkLookup;

/** Trang tra cứu công khai, chỉ đọc, chỉ có khung đang hiệu lực. */
class OpenFrameworkController extends Controller
{
    public function __invoke(Request $request): View
    {
        $filters    = $request->validate(['framework' => ['nullable', 'string', 'max:50']] + FrameworkLookup::RULES);
        $frameworks = CompetencyFramework::published()->with('organization')->orderBy('code')->get();
        // Đường dẫn cũ tới khung đã hết hiệu lực thì báo không thấy, không âm thầm mở khung khác.
        $framework  = isset($filters['framework']) ? $frameworks->firstWhere('code', $filters['framework']) : $frameworks->first();

        return view('competencyframework::open-frameworks.index', [
            'frameworks' => $frameworks,
            'framework'  => $framework,
            'filters'    => $filters,
            'groups'     => $framework ? FrameworkContent::groups($framework) : collect(),
            'standards'  => $framework ? FrameworkLookup::standards($framework, $filters)->withQueryString() : null,
        ]);
    }
}
