<?php

namespace Modules\Twin\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\AreaScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Appraisal\Models\AppraisalCycle;
use Modules\Twin\Models\TwinStateNode;
use Modules\Twin\Queries\ListTwinNodesHandler;
use Modules\Twin\Queries\ListTwinNodesQuery;
use Modules\Twin\Http\Resources\TwinStateNodeListResource;

class TwinStateNodeApiController extends Controller
{
    public function index(Request $request, ListTwinNodesHandler $handler): JsonResponse
    {
        $this->authorize('viewAny', TwinStateNode::class);

        $validated = $request->validate([
            'page'            => ['nullable', 'integer', 'min:1'],
            'size'            => ['nullable', 'integer', 'min:5', 'max:100'],
            'search'          => ['nullable', 'string', 'max:200'],
            'organization_id' => ['nullable', 'string', 'exists:organizations,id'],
            'cycle'           => ['nullable', 'uuid'],
        ]);
        $cycle = isset($validated['cycle']) ? AppraisalCycle::findOrFail($validated['cycle']) : null;
        $cycle && $this->authorize('view', $cycle);

        $sortRaw   = $request->input('sort.0');
        $sortField = is_array($sortRaw) ? (string) ($sortRaw['field'] ?? 'created_at') : 'created_at';
        $sortDir   = is_array($sortRaw) && ($sortRaw['dir'] ?? '') === 'asc' ? 'asc' : 'desc';

        $canViewAll = AreaScope::allOrganizations($request->user()) && $request->user()->can('twin.manage'); // can(): super-admin phải nêu lý do trước

        $query = new ListTwinNodesQuery(
            organizationId: $canViewAll ? ($cycle?->organization_id ?? $validated['organization_id'] ?? null) : (string) $request->user()->organization_id, // chuỗi rỗng = không khớp gì
            page:           max(1, (int) ($validated['page'] ?? 1)),
            perPage:        min(100, max(5, (int) ($validated['size'] ?? 25))),
            sortField:      $sortField,
            sortDir:        $sortDir,
            search:         $validated['search'] ?? null,
            personIds:      $cycle?->personIds(),
        );

        $paginator = $handler->handle($query);

        return response()->json([
            'data'      => TwinStateNodeListResource::collection($paginator->items()),
            'last_page' => $paginator->lastPage(),
            'total'     => $paginator->total(),
        ]);
    }
}
