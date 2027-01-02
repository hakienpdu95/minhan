<?php

namespace Modules\Evidence\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Organization\Services\MembershipSyncService;
use Modules\Evidence\Enums\EvidenceIntakeStatus;
use Modules\Evidence\Enums\EvidenceVerificationStatus;
use Modules\Evidence\Http\Resources\EvidenceListResource;
use Modules\Evidence\Models\Evidence;
use Modules\Evidence\Queries\ListEvidencesHandler;
use Modules\Evidence\Queries\ListEvidencesQuery;

class EvidenceApiController extends Controller
{
    public function __construct(private readonly MembershipSyncService $membershipSyncService)
    {
    }

    public function index(Request $request, ListEvidencesHandler $handler): JsonResponse
    {
        $this->authorize('viewAny', Evidence::class);

        $this->membershipSyncService->ensurePerson($request->user());

        $allowedIntake       = implode(',', array_column(EvidenceIntakeStatus::cases(), 'value'));
        $allowedVerification = implode(',', array_column(EvidenceVerificationStatus::cases(), 'value'));

        $validated = $request->validate([
            'page'                => ['nullable', 'integer', 'min:1'],
            'size'                => ['nullable', 'integer', 'min:5', 'max:100'],
            'search'              => ['nullable', 'string', 'max:200'],
            'intake_status'       => ['nullable', 'string', "in:$allowedIntake"],
            'verification_status' => ['nullable', 'string', "in:$allowedVerification"],
            'need'                => ['nullable', 'in:reply,resubmit'],
        ]);

        $sortRaw   = $request->input('sort.0');
        $sortField = is_array($sortRaw) ? (string) ($sortRaw['field'] ?? 'received_at') : 'received_at';
        $sortDir   = is_array($sortRaw) && ($sortRaw['dir'] ?? '') === 'asc' ? 'asc' : 'desc';

        $query = new ListEvidencesQuery(
            user:                $request->user(),
            page:                max(1, (int) ($validated['page'] ?? 1)),
            perPage:             min(100, max(5, (int) ($validated['size'] ?? 25))),
            sortField:           $sortField,
            sortDir:             $sortDir,
            search:              $validated['search'] ?? null,
            intakeStatus:        $validated['intake_status'] ?? null,
            verificationStatus:  $validated['verification_status'] ?? null,
            need:                $validated['need'] ?? null,
        );

        $paginator = $handler->handle($query);

        return response()->json([
            'data'      => EvidenceListResource::collection($paginator->items()),
            'last_page' => $paginator->lastPage(),
            'total'     => $paginator->total(),
        ]);
    }
}
