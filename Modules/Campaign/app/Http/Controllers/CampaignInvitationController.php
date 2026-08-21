<?php

namespace Modules\Campaign\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Modules\Campaign\Actions\RespondToInvitationAction;
use Modules\Campaign\Enums\ParticipantStatus;
use Modules\Campaign\Models\CampaignParticipant;

class CampaignInvitationController extends Controller
{
    public function index(Request $request)
    {
        $person = $request->user()->person;

        $invitations = $person
            ? CampaignParticipant::where('person_id', $person->id)
                ->where('status', ParticipantStatus::Invited->value)
                ->with('campaign:id,name,description')
                ->latest('invited_at')
                ->get()
            : collect();

        return view('campaign::invitations.index', compact('invitations'));
    }

    public function respond(
        CampaignParticipant $participant,
        Request $request,
        RespondToInvitationAction $action
    ): RedirectResponse {
        $person = $request->user()->person;

        abort_unless($person && $participant->person_id === $person->id, 403);

        $request->validate([
            'decision'        => ['required', 'in:accept,decline'],
            'consent_version' => ['nullable', 'string', 'max:50'],
        ]);

        try {
            $action->handle(
                $participant,
                accept: $request->input('decision') === 'accept',
                consentVersion: $request->input('consent_version', 'v1'),
            );
        } catch (\DomainException $e) {
            return back()->withErrors(['decision' => $e->getMessage()]);
        }

        return redirect()->route('backend.campaign-invitations.index')
            ->with('success', $request->input('decision') === 'accept'
                ? 'Bạn đã chấp nhận lời mời tham gia chiến dịch.'
                : 'Bạn đã từ chối lời mời tham gia chiến dịch.');
    }
}
