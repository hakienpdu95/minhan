<?php

namespace Modules\RoleProfile\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\RoleProfile\Http\Resources\RoleProfileListResource;
use Modules\RoleProfile\Models\RoleProfile;
use Modules\RoleProfile\Queries\ListRoleProfilesHandler;
use Modules\RoleProfile\Queries\ListRoleProfilesQuery;

class RoleProfileApiController extends Controller
{
    public function index(Request $request, ListRoleProfilesHandler $handler): JsonResponse
    {
        $this->authorize('viewAny', RoleProfile::class);

        $validated = $request->validate([
            'page'            => ['nullable', 'integer', 'min:1'],
            'size'            => ['nullable', 'integer', 'min:5', 'max:100'],
            'search'          => ['nullable', 'string', 'max:200'],
            'organization_id' => ['nullable', 'integer'],
            'status'          => ['nullable', 'string'],
        ]);

        $sortRaw   = $request->input('sort.0');
        $sortField = is_array($sortRaw) ? (string) ($sortRaw['field'] ?? 'created_at') : 'created_at';
        $sortDir   = is_array($sortRaw) && ($sortRaw['dir'] ?? '') === 'asc' ? 'asc' : 'desc';

        $isGlobalManager = $request->user()->can('cfm.full');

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
}
