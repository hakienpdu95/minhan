<?php

namespace Modules\Campaign\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Modules\Campaign\Actions\InviteParticipantAction;
use Modules\Campaign\Actions\UpdateParticipantStatusAction;
use Modules\Campaign\Data\InviteParticipantData;
use Modules\Campaign\Enums\ParticipantStatus;
use Modules\Campaign\Models\CampaignParticipant;
use Modules\Campaign\Models\PilotCampaign;
use Modules\Campaign\Queries\ListParticipantsHandler;
use Modules\Campaign\Queries\ListParticipantsQuery;

class CampaignParticipantController extends Controller
{
    public function index(PilotCampaign $campaign, Request $request, ListParticipantsHandler $handler)
    {
        $this->authorize('view', $campaign);

        $query = new ListParticipantsQuery(
            campaignId: $campaign->id,
            page:       max(1, $request->integer('page', 1)),
            perPage:    min(100, max(5, $request->integer('size', 25))),
            status:     $request->input('status'),
        );

        $participants = $handler->handle($query);
        $statuses     = collect(ParticipantStatus::cases())->map(fn ($s) => ['value' => $s->value, 'text' => $s->label()])->all();

        return view('campaign::participants.index', compact('campaign', 'participants', 'statuses'));
    }

    public function store(PilotCampaign $campaign, Request $request, InviteParticipantAction $action): RedirectResponse
    {
        $this->authorize('update', $campaign);

        $data = InviteParticipantData::validateAndCreate($request->all());

        try {
            $action->handle($campaign, $data);
        } catch (\DomainException $e) {
            return back()->withInput()->withErrors(['email' => $e->getMessage()]);
        }

        return back()->with('success', 'Đã gửi lời mời tới ' . $data->email . '.');
    }

    public function updateStatus(
        PilotCampaign $campaign,
        CampaignParticipant $participant,
        Request $request,
        UpdateParticipantStatusAction $action
    ): RedirectResponse {
        $this->authorize('update', $campaign);

        $request->validate(['status' => ['required', 'string']]);
        $target = ParticipantStatus::from($request->string('status')->toString());

        try {
            $action->handle($participant, $target);
        } catch (\DomainException $e) {
            return back()->withErrors(['status' => $e->getMessage()]);
        }

        return back()->with('success', 'Đã cập nhật trạng thái người tham gia.');
    }
}
