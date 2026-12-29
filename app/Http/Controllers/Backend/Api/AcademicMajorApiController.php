<?php

namespace App\Http\Controllers\Backend\Api;

use App\Enums\EducationLevel;
use App\Http\Controllers\Controller;
use App\Models\AcademicMajor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

class AcademicMajorApiController extends Controller
{
    /**
     * academic_majors không có cột parent_id — phân cấp được suy ra từ tiền tố mã, với độ dài mã
     * tùy trình độ (đại học 3/5/7, GDNN 2/4/6, sơ cấp 2/4/7). Mã GDNN lặp lại giữa các trình độ
     * nên khóa tra cứu luôn kèm trình độ.
     */
    public function index(): JsonResponse
    {
        $majors = AcademicMajor::query()->orderBy('order_column')->orderBy('code')->get();
        $byKey  = $majors->keyBy(fn (AcademicMajor $major) => $this->key($major->education_level, $major->code));

        $byParent = $majors->groupBy(fn (AcademicMajor $major) => $this->resolveParentKey($major, $byKey) ?? '');

        return response()->json([
            'data' => $this->buildTree($byParent, ''),
        ]);
    }

    /** Tìm ngành, nghề cụ thể theo mã hoặc tên cho ô chọn; level = một trình độ, "vocational" = từ sơ cấp đến cao đẳng, hoặc "any" = mọi trình độ; groups = gồm cả nhóm ngành. */
    public function options(Request $request): JsonResponse
    {
        $data   = $request->validate(['q' => ['nullable', 'string', 'max:100'], 'level' => ['nullable', 'string', 'max:30'], 'groups' => ['nullable', 'boolean']]);
        $levels = match ($data['level'] ?? '') {
            'vocational' => EducationLevel::vocational(),
            'any'        => EducationLevel::cases(),
            default      => array_filter([EducationLevel::tryFrom($data['level'] ?? '')]),
        };
        $term   = addcslashes(trim($data['q'] ?? ''), '%_\\');

        return response()->json(AcademicMajor::whereIn('major_level', $request->boolean('groups') ? [2, AcademicMajor::ASSIGNABLE_LEVEL] : [AcademicMajor::ASSIGNABLE_LEVEL])->where('is_active', true)
            ->whereIn('education_level', array_column($levels, 'value'))
            ->where(fn ($q) => $q->where('code', 'like', "{$term}%")->orWhere('name', 'like', "%{$term}%"))
            ->orderBy('name')->orderBy('code')->limit(50)->get()
            ->map(fn (AcademicMajor $major) => ['id' => $major->id, 'text' => $major->optionLabel()]));
    }

    private function key(string $educationLevel, string $code): string
    {
        return $educationLevel . ':' . $code;
    }

    private function resolveParentKey(AcademicMajor $major, Collection $byKey): ?string
    {
        $lengths = EducationLevel::from($major->education_level)->codeLengths();

        for ($level = $major->major_level - 1; $level >= 1; $level--) {
            $key = $this->key($major->education_level, substr($major->code, 0, $lengths[$level]));

            if ($byKey->has($key)) {
                return $key;
            }
        }

        return null;
    }

    private function buildTree(Collection $byParent, string $parentKey): array
    {
        return $byParent->get($parentKey, collect())
            ->map(function (AcademicMajor $major) use ($byParent) {
                $node = [
                    'id'              => $major->id,
                    'code'            => $major->code,
                    'name'            => $major->name,
                    'level'           => $major->major_level,
                    'education_level' => $major->education_level,
                    'is_active'       => (bool) $major->is_active,
                ];

                $children = $this->buildTree($byParent, $this->key($major->education_level, $major->code));
                if (! empty($children)) {
                    $node['_children'] = $children;
                }

                return $node;
            })
            ->values()
            ->all();
    }
}
