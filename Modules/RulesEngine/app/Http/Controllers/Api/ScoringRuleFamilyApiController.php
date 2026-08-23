<?php

namespace Modules\RulesEngine\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\RulesEngine\Http\Resources\ScoringRuleFamilyListResource;
use Modules\RulesEngine\Models\ScoringRuleFamily;
use Modules\RulesEngine\Queries\ListScoringRuleFamiliesHandler;
use Modules\RulesEngine\Queries\ListScoringRuleFamiliesQuery;

class ScoringRuleFamilyApiController extends Controller
{
    public function index(Request $request, ListScoringRuleFamiliesHandler $handler): JsonResponse
    {
        $this->authorize('viewAny', ScoringRuleFamily::class);

        $validated = $request->validate([
            'page'   => ['nullable', 'integer', 'min:1'],
            'size'   => ['nullable', 'integer', 'min:5', 'max:100'],
            'search' => ['nullable', 'string', 'max:200'],
        ]);

        $sortRaw   = $request->input('sort.0');
        $sortField = is_array($sortRaw) ? (string) ($sortRaw['field'] ?? 'code') : 'code';
        $sortDir   = is_array($sortRaw) && ($sortRaw['dir'] ?? '') === 'desc' ? 'desc' : 'asc';

        $query = new ListScoringRuleFamiliesQuery(
            page:      max(1, (int) ($validated['page'] ?? 1)),
            perPage:   min(100, max(5, (int) ($validated['size'] ?? 25))),
            search:    $validated['search'] ?? null,
            sortField: $sortField,
            sortDir:   $sortDir,
        );

        $paginator = $handler->handle($query);

        return response()->json([
            'data'      => ScoringRuleFamilyListResource::collection($paginator->items()),
            'last_page' => $paginator->lastPage(),
            'total'     => $paginator->total(),
        ]);
    }
}
