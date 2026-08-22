<?php

namespace Modules\RoleProfile\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Modules\RoleProfile\Queries\ListJobCategoriesHandler;
use Modules\RoleProfile\Queries\ListJobCategoriesQuery;

class JobCategoryApiController extends Controller
{
    public function index(Request $request, ListJobCategoriesHandler $handler): JsonResponse
    {
        abort_unless(
            $request->user()->can('cfm.full') || $request->user()->can('role_profile.manage_own'),
            403,
        );

        $categories = $handler->handle(new ListJobCategoriesQuery());
        $byParent   = $categories->groupBy('parent_id');

        return response()->json([
            'data' => $this->buildTree($byParent, null),
        ]);
    }

    private function buildTree(Collection $byParent, ?string $parentId): array
    {
        return $byParent->get($parentId, collect())
            ->map(function ($category) use ($byParent) {
                $node = [
                    'id'                             => $category->id,
                    'code'                           => $category->code,
                    'name'                           => $category->name,
                    'level_depth'                    => $category->level_depth,
                    'admin_skill_level_label'        => $category->administrativeSkillLevelShortLabel(),
                    'admin_skill_level_descriptions' => $category->administrativeSkillLevelDescriptions(),
                    'create_position_url'            => route('backend.job-positions.create', ['job_category_code' => $category->code]),
                ];

                $children = $this->buildTree($byParent, $category->id);
                if (! empty($children)) {
                    $node['_children'] = $children;
                }

                return $node;
            })
            ->values()
            ->all();
    }
}
