<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class WorkspaceController extends Controller
{
    public function select(Request $request): View
    {
        $person = $request->user()->person;
        $memberships = $person?->activeMemberships()->load(['organization', 'role']) ?? collect();

        return view('workspace.select', compact('memberships'));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'membership_id' => ['required', 'uuid'],
        ]);

        $person = $request->user()->person;
        $membership = $person?->activeMemberships()->firstWhere('id', $data['membership_id']);

        if ($membership === null) {
            return back()->withErrors(['membership_id' => 'Không gian làm việc không hợp lệ.']);
        }

        $request->session()->put('acting_membership_id', $membership->id);

        return redirect()->intended(route('backend.dashboard'));
    }
}
