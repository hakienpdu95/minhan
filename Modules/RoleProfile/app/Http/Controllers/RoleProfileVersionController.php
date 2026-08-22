<?php

namespace Modules\RoleProfile\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Modules\RoleProfile\Actions\CreateNewRoleProfileVersionAction;
use Modules\RoleProfile\Models\RoleProfile;

class RoleProfileVersionController extends Controller
{
    public function store(Request $request, RoleProfile $roleProfile, CreateNewRoleProfileVersionAction $action): RedirectResponse
    {
        $this->authorize('update', $roleProfile);

        $request->validate([
            'version' => ['required', 'string', 'max:20'],
        ]);

        $newProfile = $action->handle($roleProfile, $request->string('version')->toString());

        return redirect()->route('backend.role-profiles.edit', $newProfile)
            ->with('success', 'Đã tạo phiên bản mới "' . $newProfile->version . '" từ "' . $roleProfile->version . '".');
    }
}
