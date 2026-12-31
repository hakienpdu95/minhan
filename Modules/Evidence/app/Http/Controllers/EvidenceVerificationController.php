<?php

namespace Modules\Evidence\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Modules\Organization\Services\MembershipSyncService;
use Modules\Evidence\Actions\VerifyEvidenceAction;
use Modules\Evidence\Data\VerifyEvidenceData;
use Modules\Evidence\Models\Evidence;
use Modules\Evidence\Queries\ListMappableCriteriaHandler;
use Modules\Evidence\Queries\ListMappableCriteriaQuery;
use Modules\Evidence\Queries\ListPendingVerificationsHandler;
use Modules\Evidence\Queries\ListPendingVerificationsQuery;

class EvidenceVerificationController extends Controller
{
    public function __construct(private readonly MembershipSyncService $membershipSyncService) {}

    public function index(Request $request, ListPendingVerificationsHandler $handler, ListMappableCriteriaHandler $criteriaHandler)
    {
        $this->authorize('evidence.restricted_view');

        $evidences = $handler->handle(new ListPendingVerificationsQuery(
            reviewer: $request->user(),
            page: max(1, (int) $request->integer('page', 1)),
        ));

        $criteriaGroups = $criteriaHandler->handle(new ListMappableCriteriaQuery());

        return view('evidence::verifications.index', compact('evidences', 'criteriaGroups'));
    }

    public function store(Request $request, Evidence $evidence, VerifyEvidenceAction $action): RedirectResponse
    {
        $this->authorize('verify', $evidence);

        $verifier = $this->membershipSyncService->ensurePerson($request->user());
        $data     = VerifyEvidenceData::validateAndCreate($request->all());

        try {
            $verification = $action->handle($evidence, $verifier, $request->user(), $data);
        } catch (\DomainException $e) {
            throw ValidationException::withMessages(['error' => $e->getMessage()]);
        }

        return redirect()->route('backend.evidence-verifications.index')
            ->with('success', 'Đã cập nhật kết quả xác minh: ' . $verification->verification_status->label() . '.');
    }
}
