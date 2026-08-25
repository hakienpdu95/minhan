<?php

namespace App\Http\Controllers\Backend\Api;

use App\Http\Controllers\Controller;
use App\Models\AcademicMajor;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Collection;

class AcademicMajorApiController extends Controller
{
    /**
     * academic_majors không có cột parent_id — phân cấp được suy ra từ tiền
     * tố mã ngành: nhóm cấp 1 (3 ký tự) → nhóm cấp 2 (5 ký tự, tiền tố khớp
     * nhóm cấp 1) → ngành cấp 3 (7 ký tự, tiền tố khớp nhóm cấp 2).
     */
    public function index(): JsonResponse
    {
        $majors = AcademicMajor::query()->orderBy('order_column')->orderBy('code')->get();
        $byCode = $majors->keyBy('code');

        $byParent = $majors->groupBy(fn (AcademicMajor $major) => $this->resolveParentCode($major, $byCode));

        return response()->json([
            'data' => $this->buildTree($byParent, null),
        ]);
    }

    private function resolveParentCode(AcademicMajor $major, Collection $byCode): ?string
    {
        return match ($major->major_level) {
            3 => $byCode->has($p5 = substr($major->code, 0, 5)) ? $p5
                : ($byCode->has($p3 = substr($major->code, 0, 3)) ? $p3 : null),
            2 => $byCode->has($p3 = substr($major->code, 0, 3)) ? $p3 : null,
            default => null,
        };
    }

    private function buildTree(Collection $byParent, ?string $parentCode): array
    {
        return $byParent->get($parentCode, collect())
            ->map(function (AcademicMajor $major) use ($byParent) {
                $node = [
                    'id'              => $major->id,
                    'code'            => $major->code,
                    'name'            => $major->name,
                    'level'           => $major->major_level,
                    'education_level' => $major->education_level,
                    'is_active'       => (bool) $major->is_active,
                ];

                $children = $this->buildTree($byParent, $major->code);
                if (! empty($children)) {
                    $node['_children'] = $children;
                }

                return $node;
            })
            ->values()
            ->all();
    }
}
