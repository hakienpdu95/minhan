<?php

namespace Modules\Evidence\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Modules\Organization\Services\MembershipSyncService;
use Modules\Evidence\Actions\ResolveClarificationRequestAction;
use Modules\Evidence\Actions\StoreClarificationRequestAction;
use Modules\Evidence\Data\StoreClarificationRequestData;
use Modules\Evidence\Models\Evidence;
use Modules\Evidence\Models\EvidenceClarificationRequest;

class EvidenceClarificationRequestController extends Controller
{
    public function __construct(private readonly MembershipSyncService $membershipSyncService) {}

    public function store(Request $request, Evidence $evidence, StoreClarificationRequestAction $action): RedirectResponse
    {
        $this->authorize('requestClarification', $evidence);

        $requester = $this->membershipSyncService->ensurePerson($request->user());
        $data      = StoreClarificationRequestData::validateAndCreate($request->all());

        $action->handle($evidence, $requester, $data);

        return redirect()->route('backend.evidence-verifications.index')
            ->with('success', 'Đã gửi yêu cầu làm rõ cho minh chứng "' . $evidence->title . '".');
    }

    public function resolve(EvidenceClarificationRequest $clarification_request, ResolveClarificationRequestAction $action): RedirectResponse
    {
        $this->authorize('resolve', $clarification_request);

        $action->handle($clarification_request);

        return redirect()->back()
            ->with('success', 'Đã đánh dấu xử lý xong yêu cầu làm rõ.');
    }
}
