<?php

namespace Modules\RoleProfile\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\AreaScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\CompetencyFramework\Enums\ProficiencyScale;
use Modules\RoleProfile\Http\Resources\RoleProfileListResource;
use Modules\RoleProfile\Models\RoleProfile;
use Modules\RoleProfile\Queries\ListRoleProfilesHandler;
use Modules\RoleProfile\Queries\ListRoleProfilesQuery;
use Modules\RoleProfile\Support\SelectableCompetencies;

class RoleProfileApiController extends Controller
{
    public function index(Request $request, ListRoleProfilesHandler $handler): JsonResponse
    {
        $this->authorize('viewAny', RoleProfile::class);

        $validated = $request->validate([
            'page'            => ['nullable', 'integer', 'min:1'],
            'size'            => ['nullable', 'integer', 'min:5', 'max:100'],
            'search'          => ['nullable', 'string', 'max:200'],
            'organization_id' => ['nullable', 'uuid'],
            'status'          => ['nullable', 'string'],
        ]);

        $sortRaw   = $request->input('sort.0');
        $sortField = is_array($sortRaw) ? (string) ($sortRaw['field'] ?? 'created_at') : 'created_at';
        $sortDir   = is_array($sortRaw) && ($sortRaw['dir'] ?? '') === 'asc' ? 'asc' : 'desc';

        $isGlobalManager = AreaScope::allOrganizations($request->user());

        $query = new ListRoleProfilesQuery(
            page:           max(1, (int) ($validated['page'] ?? 1)),
            perPage:        min(100, max(5, (int) ($validated['size'] ?? 25))),
            sortField:      $sortField,
            sortDir:        $sortDir,
            search:         $validated['search'] ?? null,
            organizationId: $isGlobalManager ? ($validated['organization_id'] ?? null) : $request->user()->organization_id,
            status:         $validated['status'] ?? null,
        );

        $paginator = $handler->handle($query);

        return response()->json([
            'data'      => RoleProfileListResource::collection($paginator->items()),
            'last_page' => $paginator->lastPage(),
            'total'     => $paginator->total(),
        ]);
    }

    /** Cho trang tạo hồ sơ: khung chọn được, khung nên điền sẵn, và các vị trí chép năng lực được. */
    public function competencySources(Request $request): JsonResponse
    {
        $this->authorize('create', RoleProfile::class);
        $request->validate(['organization_id' => ['nullable', 'uuid']]);
        $organizationId = AreaScope::allOrganizations($request->user()) ? $request->input('organization_id') : $request->user()->organization_id;
        if ($organizationId === null) {
            return response()->json(['framework' => null, 'own' => false, 'frameworks' => [], 'profiles' => []]);
        }

        $profiles = RoleProfile::notRetired()->where('organization_id', $organizationId)->whereNotNull('framework_code')->has('competencies')
            ->with(['jobPosition:id,name', 'competencies.competency:id,code,name'])->get();
        // Chỉ tính năng lực còn trong khung, đúng với những gì sẽ được chép.
        $allowed  = $profiles->unique('framework_code')->mapWithKeys(fn (RoleProfile $profile) => [$profile->framework_code => SelectableCompetencies::for($profile)->pluck('id')->flip()]);
        $profiles->each(fn (RoleProfile $profile) => $profile->setRelation('competencies', $profile->competencies->filter(fn ($row) => $allowed[$profile->framework_code]->has($row->competency_id))));

        $options = SelectableCompetencies::options($organizationId);
        $own     = $options->whereNotNull('organization_id')->pluck('code');
        $used    = $profiles->countBy('framework_code')->sortDesc()->keys()->intersect($options->pluck('code'));

        return response()->json([
            // Khung riêng của tổ chức trước, khung dùng chung sau; trong mỗi loại lấy khung đang được dùng nhiều nhất.
            'framework'  => $framework = $used->intersect($own)->first() ?? $own->first() ?? $used->first(),
            'own'        => $own->contains($framework),
            'frameworks' => $options->map(fn ($framework) => ['value' => $framework->code, 'text' => SelectableCompetencies::label($framework)]),
            'profiles'  => $profiles->filter(fn (RoleProfile $profile) => $profile->competencies->isNotEmpty())->sortBy('jobPosition.name')->values()->map(fn (RoleProfile $profile) => [
                'id'        => $profile->id,
                'framework' => $profile->framework_code,
                'text'      => "{$profile->jobPosition?->name} ({$profile->version}, {$profile->competencies->count()} năng lực)",
                'levels'    => $profile->competencies->sortBy('competency.code')->groupBy(fn ($row) => ProficiencyScale::range("{$row->min_level} đến {$row->target_level}"))
                    ->map(fn ($rows) => $rows->pluck('competency.name')->implode(', ')),
            ]),
        ]);
    }
}
