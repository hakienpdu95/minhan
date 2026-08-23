<?php

namespace Modules\CompetencyFramework\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\CompetencyFramework\Enums\CompetencyFrameworkStatus;
use Modules\CompetencyFramework\Http\Resources\CompetencyFrameworkListResource;
use Modules\CompetencyFramework\Models\CompetencyFramework;
use Modules\CompetencyFramework\Queries\ListCompetencyFrameworksHandler;
use Modules\CompetencyFramework\Queries\ListCompetencyFrameworksQuery;

class CompetencyFrameworkApiController extends Controller
{
    public function index(Request $request, ListCompetencyFrameworksHandler $handler): JsonResponse
    {
        $this->authorize('viewAny', CompetencyFramework::class);

        $allowedStatuses = implode(',', array_column(CompetencyFrameworkStatus::cases(), 'value'));

        $validated = $request->validate([
            'page'   => ['nullable', 'integer', 'min:1'],
            'size'   => ['nullable', 'integer', 'min:5', 'max:100'],
            'search' => ['nullable', 'string', 'max:200'],
            'status' => ['nullable', 'string', "in:$allowedStatuses"],
        ]);

        $sortRaw   = $request->input('sort.0');
        $sortField = is_array($sortRaw) ? (string) ($sortRaw['field'] ?? 'created_at') : 'created_at';
        $sortDir   = is_array($sortRaw) && ($sortRaw['dir'] ?? '') === 'asc' ? 'asc' : 'desc';

        $query = new ListCompetencyFrameworksQuery(
            page:      max(1, (int) ($validated['page'] ?? 1)),
            perPage:   min(100, max(5, (int) ($validated['size'] ?? 25))),
            sortField: $sortField,
            sortDir:   $sortDir,
            search:    $validated['search'] ?? null,
            status:    $validated['status'] ?? null,
        );

        $paginator = $handler->handle($query);

        return response()->json([
            'data'      => CompetencyFrameworkListResource::collection($paginator->items()),
            'last_page' => $paginator->lastPage(),
            'total'     => $paginator->total(),
        ]);
    }
}
