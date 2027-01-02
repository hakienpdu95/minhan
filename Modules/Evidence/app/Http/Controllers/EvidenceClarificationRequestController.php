<?php

namespace Modules\Evidence\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Services\AssessmentNotifier;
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

    public function store(Request $request, Evidence $evidence, StoreClarificationRequestAction $action, AssessmentNotifier $notifier): RedirectResponse
    {
        $this->authorize('requestClarification', $evidence);

        $requester = $this->membershipSyncService->ensurePerson($request->user());
        $data      = StoreClarificationRequestData::validateAndCreate($request->all());

        $action->handle($evidence, $requester, $data);
        $notifier->clarificationAsked($evidence, $request->user());

        return redirect()->route('backend.evidences.show', $evidence)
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
