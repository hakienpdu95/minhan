<?php

namespace Modules\Twin\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Twin\Http\Resources\MyTwinNodeListResource;
use Modules\Twin\Models\TwinStateNode;
use Modules\Twin\Queries\ListMyTwinNodesHandler;
use Modules\Twin\Queries\ListMyTwinNodesQuery;

class MyTwinNodeApiController extends Controller
{
    public function index(Request $request, ListMyTwinNodesHandler $handler): JsonResponse
    {
        $this->authorize('viewSelf', TwinStateNode::class);

        $person = $request->user()->person;

        if ($person === null) {
            return response()->json(['data' => [], 'last_page' => 1, 'total' => 0]);
        }

        $validated = $request->validate([
            'page'   => ['nullable', 'integer', 'min:1'],
            'size'   => ['nullable', 'integer', 'min:5', 'max:100'],
            'search' => ['nullable', 'string', 'max:200'],
        ]);

        $sortRaw   = $request->input('sort.0');
        $sortField = is_array($sortRaw) ? (string) ($sortRaw['field'] ?? 'created_at') : 'created_at';
        $sortDir   = is_array($sortRaw) && ($sortRaw['dir'] ?? '') === 'asc' ? 'asc' : 'desc';

        $query = new ListMyTwinNodesQuery(
            personId:  $person->id,
            page:      max(1, (int) ($validated['page'] ?? 1)),
            perPage:   min(100, max(5, (int) ($validated['size'] ?? 25))),
            sortField: $sortField,
            sortDir:   $sortDir,
            search:    $validated['search'] ?? null,
        );

        $paginator = $handler->handle($query);

        return response()->json([
            'data'      => MyTwinNodeListResource::collection($paginator->items()),
            'last_page' => $paginator->lastPage(),
            'total'     => $paginator->total(),
        ]);
    }
}
