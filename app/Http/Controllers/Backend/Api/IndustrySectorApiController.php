<?php

namespace App\Http\Controllers\Backend\Api;

use App\Http\Controllers\Controller;
use App\Models\IndustrySector;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Collection;

class IndustrySectorApiController extends Controller
{
    public function index(): JsonResponse
    {
        $sectors  = IndustrySector::query()->orderBy('order_column')->orderBy('code')->get();
        $byParent = $sectors->groupBy('parent_id');

        return response()->json([
            'data' => $this->buildTree($byParent, null),
        ]);
    }

    private function buildTree(Collection $byParent, ?string $parentId): array
    {
        return $byParent->get($parentId, collect())
            ->map(function (IndustrySector $sector) use ($byParent) {
                $node = [
                    'id'        => $sector->id,
                    'code'      => $sector->code,
                    'name'      => $sector->name,
                    'level'     => $sector->level,
                    'is_active' => (bool) $sector->is_active,
                ];

                $children = $this->buildTree($byParent, $sector->id);
                if (! empty($children)) {
                    $node['_children'] = $children;
                }

                return $node;
            })
            ->values()
            ->all();
    }
}
