<?php

namespace Modules\Evidence\Http\Controllers;

use App\Http\Controllers\Backend\Concerns\ListsRecords;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Modules\Organization\Services\MembershipSyncService;
use Illuminate\Support\Str;
use Modules\Evidence\Actions\VerifyEvidenceAction;
use Modules\Evidence\Data\VerifyEvidenceData;
use Modules\Evidence\Models\Evidence;
use Modules\Evidence\Queries\ListPendingVerificationsHandler;
use Modules\Evidence\Queries\ListPendingVerificationsQuery;

class EvidenceVerificationController extends Controller
{
    use ListsRecords;

    public function __construct(private readonly MembershipSyncService $membershipSyncService) {}

    public function index(Request $request, ListPendingVerificationsHandler $handler)
    {
        $this->authorize('evidence.restricted_view');

        $evidences = $handler->handle(new ListPendingVerificationsQuery(
            reviewer: $request->user(),
            page: max(1, (int) $request->integer('page', 1)),
            perPage: $this->perPage(),
            term: $this->term(),
            sort: is_string($request->query('sort')) ? $request->query('sort') : null,
            descending: $request->query('dir') === 'desc',
        ));

        return view('evidence::verifications.index', compact('evidences'));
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

        // Duyệt xong mà chưa có tiêu chí nào được xác nhận thì chưa chấm được: ở lại trang để làm nốt.
        $unfinished = $evidence->fresh()->isUsableForScoring() && ! $evidence->isMapped();

        return redirect()->route(...($unfinished ? ['backend.evidences.show', $evidence] : ['backend.evidence-verifications.index']))
            ->with('success', "\"{$evidence->title}\": " . Str::lcfirst($verification->verification_status->label()) . '.');
    }
}
