<?php

namespace Modules\Person\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Modules\Person\Actions\AcceptInvitationAction;
use Modules\Person\Actions\Backend\InvitePersonAction;
use Modules\Person\Actions\Backend\ResendInvitationAction;
use Modules\Person\Actions\Backend\RevokeInvitationAction;
use Modules\Person\Data\Requests\InvitePersonData;
use Modules\Person\Enums\InvitationStatus;
use Modules\Person\Models\Invitation;
use Spatie\Permission\Models\Role;

class InvitationController extends Controller
{
    public function __construct()
    {
        $this->authorizeResource(Invitation::class, 'invitation');
    }

    public function index(Request $request)
    {
        $invitations = Invitation::query()
            ->with(['person:id,legal_name', 'invitedBy:id,name', 'proposedRole:id,name'])
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')))
            ->orderByDesc('created_at')
            ->paginate(20)
            ->withQueryString();

        $statuses = InvitationStatus::cases();

        return view('person::invitations.index', compact('invitations', 'statuses'));
    }

    public function create()
    {
        $roles = Role::orderBy('name')->get(['id', 'name']);

        return view('person::invitations.create', compact('roles'));
    }

    public function store(Request $request, InvitePersonAction $action): RedirectResponse
    {
        $data   = InvitePersonData::validateAndCreate($request->all());
        $result = $action->handle($data);

        // NOTE: gửi email thật là công việc của Notification/Mail — ngoài phạm vi
        // ID-03 (chỉ yêu cầu token one-time + hash). Hiện hiển thị link trực tiếp
        // cho admin copy gửi tay — chưa wire Mail::send thật.
        $acceptUrl = route('invitations.accept.show', $result['plain_token']);

        return redirect()->route('backend.invitations.show', $result['invitation'])
            ->with('success', 'Đã tạo invitation.')
            ->with('accept_url', $acceptUrl);
    }

    public function show(Invitation $invitation)
    {
        $invitation->loadMissing(['person', 'invitedBy:id,name', 'proposedRole:id,name']);

        return view('person::invitations.show', compact('invitation'));
    }

    public function revoke(Invitation $invitation, RevokeInvitationAction $action): RedirectResponse
    {
        $this->authorize('update', $invitation);
        $action->handle($invitation);

        return back()->with('success', 'Đã thu hồi invitation.');
    }

    public function resend(Invitation $invitation, ResendInvitationAction $action): RedirectResponse
    {
        $this->authorize('update', $invitation);
        $result = $action->handle($invitation);

        $acceptUrl = route('invitations.accept.show', $result['plain_token']);

        return redirect()->route('backend.invitations.show', $result['invitation'])
            ->with('success', 'Đã gửi lại invitation (token cũ đã bị revoke).')
            ->with('accept_url', $acceptUrl);
    }

    // ── Public accept flow — không cần auth ─────────────────────────────────

    public function showAccept(string $token): View
    {
        $invitation = Invitation::where('token_hash', hash('sha256', $token))->firstOrFail();

        return view('person::invitations.accept', compact('invitation', 'token'));
    }

    public function accept(Request $request, string $token, AcceptInvitationAction $action): RedirectResponse
    {
        $validated = $request->validate([
            'name'     => ['required', 'string', 'max:255'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $action->handle($token, $validated['name'], $validated['password']);

        return redirect()->route('login')->with('success', 'Đã kích hoạt tài khoản — vui lòng đăng nhập.');
    }
}
