<?php

namespace Modules\Appraisal\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\AreaScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Appraisal\Enums\AppraisalCycleStatus;
use Modules\Appraisal\Http\Resources\AppraisalCycleListResource;
use Modules\Appraisal\Models\AppraisalCycle;
use Modules\Appraisal\Queries\ListAppraisalCyclesHandler;
use Modules\Appraisal\Queries\ListAppraisalCyclesQuery;

class AppraisalCycleApiController extends Controller
{
    public function index(Request $request, ListAppraisalCyclesHandler $handler): JsonResponse
    {
        $this->authorize('viewAny', AppraisalCycle::class);

        $allowedStatuses = implode(',', array_column(AppraisalCycleStatus::cases(), 'value'));

        $validated = $request->validate([
            'page'            => ['nullable', 'integer', 'min:1'],
            'size'            => ['nullable', 'integer', 'min:5', 'max:100'],
            'search'          => ['nullable', 'string', 'max:200'],
            'organization_id' => ['nullable', 'string', 'exists:organizations,id'],
            'status'          => ['nullable', 'string', "in:$allowedStatuses"],
        ]);

        $sortRaw   = $request->input('sort.0');
        $sortField = is_array($sortRaw) ? (string) ($sortRaw['field'] ?? 'start_date') : 'start_date';
        $sortDir   = is_array($sortRaw) && ($sortRaw['dir'] ?? '') === 'asc' ? 'asc' : 'desc';

        $isGlobalManager = AreaScope::allOrganizations($request->user());

        $query = new ListAppraisalCyclesQuery(
            organizationId: $isGlobalManager ? ($validated['organization_id'] ?? null) : $request->user()->organization_id,
            page:           max(1, (int) ($validated['page'] ?? 1)),
            perPage:        min(100, max(5, (int) ($validated['size'] ?? 25))),
            search:         $validated['search'] ?? null,
            status:         $validated['status'] ?? null,
            sortField:      $sortField,
            sortDir:        $sortDir,
        );

        $paginator = $handler->handle($query);

        return response()->json([
            'data'      => AppraisalCycleListResource::collection($paginator->items()),
            'last_page' => $paginator->lastPage(),
            'total'     => $paginator->total(),
        ]);
    }
}
