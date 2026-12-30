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
        $data = $request->validate(['change_reason' => ['required', 'string', 'max:500']], ['change_reason.required' => 'Ghi lý do tạo phiên bản mới.', 'change_reason.max' => 'Lý do dài tối đa 500 ký tự.']);
        $new  = $action->handle($roleProfile, $data['change_reason']);

        return redirect()->route('backend.role-profiles.edit', $new)->with('success', "Đã tạo bản nháp {$new->version}, chép từ {$new->source->version}.");
    }
}
