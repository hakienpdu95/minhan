<?php

namespace Modules\RoleProfile\Http\Controllers\Api;

use App\Enums\OrganizationType;
use App\Http\Controllers\Controller;
use App\Support\AreaScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\RoleProfile\Enums\JobPositionSectorType;
use Modules\RoleProfile\Http\Resources\JobPositionListResource;
use Modules\RoleProfile\Models\JobPosition;
use Modules\RoleProfile\Models\RoleProfile;
use Modules\RoleProfile\Queries\ListJobPositionsHandler;
use Modules\RoleProfile\Queries\ListJobPositionsQuery;
use Modules\RoleProfile\Support\PositionCatalog;

class JobPositionApiController extends Controller
{
    /** Cây nghề cho ô "Tên vị trí". */
    public function suggestions(Request $request): JsonResponse
    {
        $this->authorize('viewAny', JobPosition::class);

        $user            = $request->user();
        $isGlobalManager = AreaScope::allOrganizations($user);
        $orgType         = $user->organization?->org_type;

        $allowedSectors = match (true) {
            $isGlobalManager => [
                JobPositionSectorType::PublicSector->value,
                JobPositionSectorType::PrivateSector->value,
                JobPositionSectorType::Common->value,
            ],
            in_array($orgType, [OrganizationType::Authority, OrganizationType::TrainingCenter], true) => [
                JobPositionSectorType::PublicSector->value,
                JobPositionSectorType::Common->value,
            ],
            $orgType === OrganizationType::Enterprise => [
                JobPositionSectorType::PrivateSector->value,
                JobPositionSectorType::Common->value,
            ],
            default => [JobPositionSectorType::Common->value],
        };

        $allowCreate = $isGlobalManager
            || ! in_array($orgType, [OrganizationType::Authority, OrganizationType::TrainingCenter], true);

        return response()->json(PositionCatalog::tree($allowedSectors) + ['allow_create' => $allowCreate]);
    }

    /** Cây vị trí cho ô "Vị trí việc làm" khi tạo hồ sơ. */
    public function tree(Request $request): JsonResponse
    {
        $this->authorize('create', RoleProfile::class);

        return response()->json(PositionCatalog::positions($request->user()));
    }

    public function index(Request $request, ListJobPositionsHandler $handler): JsonResponse
    {
        $this->authorize('viewAny', JobPosition::class);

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

        $query = new ListJobPositionsQuery(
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
            'data'      => JobPositionListResource::collection($paginator->items()),
            'last_page' => $paginator->lastPage(),
            'total'     => $paginator->total(),
        ]);
    }
}
