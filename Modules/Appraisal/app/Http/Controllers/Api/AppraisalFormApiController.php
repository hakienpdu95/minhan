<?php

namespace Modules\Appraisal\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Appraisal\Enums\AppraisalFormStatus;
use Modules\Appraisal\Enums\AssessmentMethod;
use Modules\Appraisal\Http\Resources\AppraisalFormListResource;
use Modules\Appraisal\Queries\ListMyAppraisalFormsHandler;
use Modules\Appraisal\Queries\ListMyAppraisalFormsQuery;

class AppraisalFormApiController extends Controller
{
    public function index(Request $request, ListMyAppraisalFormsHandler $handler): JsonResponse
    {
        $person = $request->user()->person;

        if ($person === null) {
            return response()->json(['data' => [], 'last_page' => 1, 'total' => 0]);
        }

        $allowedStatuses = implode(',', array_column(AppraisalFormStatus::cases(), 'value'));
        $allowedMethods  = implode(',', array_column(AssessmentMethod::cases(), 'value'));

        $validated = $request->validate([
            'page'              => ['nullable', 'integer', 'min:1'],
            'size'              => ['nullable', 'integer', 'min:5', 'max:100'],
            'search'            => ['nullable', 'string', 'max:200'],
            'status'            => ['nullable', 'string', "in:$allowedStatuses"],
            'assessment_method' => ['nullable', 'string', "in:$allowedMethods"],
        ]);

        $sortRaw   = $request->input('sort.0');
        $sortField = is_array($sortRaw) ? (string) ($sortRaw['field'] ?? 'created_at') : 'created_at';
        $sortDir   = is_array($sortRaw) && ($sortRaw['dir'] ?? '') === 'asc' ? 'asc' : 'desc';

        $query = new ListMyAppraisalFormsQuery(
            assessorPersonId: $person->id,
            page:             max(1, (int) ($validated['page'] ?? 1)),
            perPage:          min(100, max(5, (int) ($validated['size'] ?? 25))),
            sortField:        $sortField,
            sortDir:          $sortDir,
            search:           $validated['search'] ?? null,
            status:           $validated['status'] ?? null,
            assessmentMethod: $validated['assessment_method'] ?? null,
        );

        $paginator = $handler->handle($query);

        return response()->json([
            'data'      => AppraisalFormListResource::collection($paginator->items()),
            'last_page' => $paginator->lastPage(),
            'total'     => $paginator->total(),
        ]);
    }
}
