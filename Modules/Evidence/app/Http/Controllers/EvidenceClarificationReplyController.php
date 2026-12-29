<?php

namespace Modules\Evidence\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Modules\Organization\Services\MembershipSyncService;
use Modules\Evidence\Actions\ReplyClarificationRequestAction;
use Modules\Evidence\Data\ReplyClarificationRequestData;
use Modules\Evidence\Models\EvidenceClarificationRequest;

class EvidenceClarificationReplyController extends Controller
{
    public function __construct(private readonly MembershipSyncService $membershipSyncService) {}

    public function store(Request $request, EvidenceClarificationRequest $clarification_request, ReplyClarificationRequestAction $action): RedirectResponse
    {
        $this->authorize('reply', $clarification_request);

        $sender = $this->membershipSyncService->ensurePerson($request->user());
        $data   = ReplyClarificationRequestData::validateAndCreate($request->all());

        $action->handle($clarification_request, $sender, $data);

        return redirect()->back()
            ->with('success', 'Đã gửi phản hồi.');
    }
}
