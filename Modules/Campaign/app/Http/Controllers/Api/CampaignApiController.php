<?php

namespace Modules\Campaign\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Campaign\Enums\CampaignStatus;
use Modules\Campaign\Http\Resources\CampaignListResource;
use Modules\Campaign\Models\PilotCampaign;
use Modules\Campaign\Queries\ListCampaignsHandler;
use Modules\Campaign\Queries\ListCampaignsQuery;

class CampaignApiController extends Controller
{
    public function index(Request $request, ListCampaignsHandler $handler): JsonResponse
    {
        $this->authorize('viewAny', PilotCampaign::class);

        $allowedStatuses = implode(',', array_column(CampaignStatus::cases(), 'value'));

        $validated = $request->validate([
            'page'            => ['nullable', 'integer', 'min:1'],
            'size'            => ['nullable', 'integer', 'min:5', 'max:100'],
            'search'          => ['nullable', 'string', 'max:200'],
            'organization_id' => ['nullable', 'string', 'exists:organizations,id'],
            'status'          => ['nullable', 'string', "in:$allowedStatuses"],
        ]);

        $sortRaw   = $request->input('sort.0');
        $sortField = is_array($sortRaw) ? (string) ($sortRaw['field'] ?? 'created_at') : 'created_at';
        $sortDir   = is_array($sortRaw) && ($sortRaw['dir'] ?? '') === 'asc' ? 'asc' : 'desc';

        $isGlobalManager = $request->user()->can('campaign.manage');

        $query = new ListCampaignsQuery(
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
            'data'      => CampaignListResource::collection($paginator->items()),
            'last_page' => $paginator->lastPage(),
            'total'     => $paginator->total(),
        ]);
    }
}
