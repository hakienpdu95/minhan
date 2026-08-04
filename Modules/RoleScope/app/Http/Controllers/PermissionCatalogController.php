<?php

namespace Modules\RoleScope\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Modules\RoleScope\Models\PermissionDefinition;

/** SRS01-FR-RBAC-002 (GAP_ANALYSIS_v1.0.md §3.3 RBAC-01) — catalog read-only. */
class PermissionCatalogController extends Controller
{
    public function index(Request $request)
    {
        $this->authorize('viewAny', PermissionDefinition::class);

        $definitions = PermissionDefinition::query()
            ->when($request->filled('resource'), fn ($q) => $q->where('resource', $request->string('resource')))
            ->when($request->filled('sensitivity'), fn ($q) => $q->where('sensitivity', $request->string('sensitivity')))
            ->orderBy('resource')->orderBy('action')
            ->paginate(30)
            ->withQueryString();

        $resources = PermissionDefinition::query()->distinct()->orderBy('resource')->pluck('resource');

        return view('rolescope::permission-catalog.index', compact('definitions', 'resources'));
    }
}
