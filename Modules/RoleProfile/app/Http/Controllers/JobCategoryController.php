<?php

namespace Modules\RoleProfile\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Modules\RoleProfile\Models\JobCategory;
use Modules\RoleProfile\Queries\ListJobCategoryChildrenHandler;
use Modules\RoleProfile\Queries\ListJobCategoryChildrenQuery;

class JobCategoryController extends Controller
{
    public function index(Request $request, ListJobCategoryChildrenHandler $handler)
    {
        abort_unless(
            $request->user()->can('cfm.full') || $request->user()->can('role_profile.manage_own'),
            403,
        );

        $search   = $request->input('search');
        $parentId = $request->integer('parent') ?: null;
        $parent   = $parentId ? JobCategory::findOrFail($parentId) : null;

        $breadcrumbs = [];
        $node        = $parent;
        while ($node) {
            array_unshift($breadcrumbs, $node);
            $node = $node->parent;
        }

        $query = new ListJobCategoryChildrenQuery(parentId: $parent?->id, search: $search);
        $items = $handler->handle($query);

        return view('roleprofile::job-categories.index', compact('items', 'parent', 'breadcrumbs', 'search'));
    }
}
