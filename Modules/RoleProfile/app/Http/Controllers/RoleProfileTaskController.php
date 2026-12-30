<?php

namespace Modules\RoleProfile\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Modules\RoleProfile\Actions\DestroyRoleProfileTaskAction;
use Modules\RoleProfile\Actions\StoreRoleProfileTaskAction;
use Modules\RoleProfile\Data\StoreRoleProfileTaskData;
use Modules\RoleProfile\Models\RoleProfile;
use Modules\RoleProfile\Models\RoleProfileTask;

class RoleProfileTaskController extends Controller
{
    public function store(Request $request, RoleProfile $roleProfile, StoreRoleProfileTaskAction $action): RedirectResponse
    {
        $this->authorize('update', $roleProfile);

        $action->handle($roleProfile, StoreRoleProfileTaskData::validateAndCreate($request->all()));

        return redirect()->to(route('backend.role-profiles.edit', $roleProfile) . '#nhiem-vu')
            ->with('success', 'Đã thêm nhiệm vụ.');
    }

    public function update(Request $request, RoleProfile $roleProfile, RoleProfileTask $task): RedirectResponse
    {
        $this->authorize('update', $roleProfile);
        $data = $request->validate([
            'name'                => ['required', 'string', 'max:255'],
            'description'         => ['nullable', 'string', 'max:20000'],
            'expected_output'     => ['nullable', 'string', 'max:20000'],
            'evaluation_criteria' => ['nullable', 'string', 'max:20000'],
        ]);
        RoleProfile::whileDraft($roleProfile->id, fn () => $task->update($data));

        return redirect()->to(route('backend.role-profiles.edit', $roleProfile) . '#nhiem-vu')->with('success', 'Đã lưu nhiệm vụ.');
    }

    public function destroy(RoleProfile $roleProfile, RoleProfileTask $task, DestroyRoleProfileTaskAction $action): RedirectResponse
    {
        $this->authorize('update', $roleProfile);

        $action->handle($task);

        return redirect()->to(route('backend.role-profiles.edit', $roleProfile) . '#nhiem-vu')
            ->with('success', 'Đã xóa nhiệm vụ.');
    }
}
