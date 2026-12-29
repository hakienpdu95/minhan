<?php

namespace Modules\RoleProfile\Http\Controllers\Api;

use App\Enums\OrganizationType;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\RoleProfile\Enums\JobPositionSectorType;
use Modules\RoleProfile\Http\Resources\JobPositionListResource;
use Modules\RoleProfile\Models\JobPosition;
use Modules\RoleProfile\Queries\ListJobPositionsHandler;
use Modules\RoleProfile\Queries\ListJobPositionsQuery;

class JobPositionApiController extends Controller
{
    public function suggestions(Request $request): JsonResponse
    {
        $this->authorize('viewAny', JobPosition::class);

        $user            = $request->user();
        $isGlobalManager = $user->can('cfm.full');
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

        $positions = JobPosition::query()
            ->whereNull('organization_id')
            ->whereIn('sector_type', $allowedSectors)
            ->assignable()
            ->with('jobCategory:id,code')
            ->orderBy('name')
            ->get(['id', 'name', 'code', 'job_category_id']);

        return response()->json([
            'data' => $positions->map(fn (JobPosition $p) => [
                'id'                => $p->id,
                'name'              => $p->name,
                'code'              => $p->code,
                'job_category_code' => $p->jobCategory?->code,
            ]),
            'allow_create' => $allowCreate,
        ]);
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

        $isGlobalManager = $request->user()->can('cfm.full');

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
