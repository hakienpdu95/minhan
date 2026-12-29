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

        $payload = $request->all();
        foreach (['complexity_level', 'risk_level'] as $key) {
            if (($payload[$key] ?? null) === '') {
                $payload[$key] = null;
            }
        }

        $data = StoreRoleProfileTaskData::validateAndCreate($payload);
        $action->handle($roleProfile, $data);

        return redirect()->route('backend.role-profiles.edit', $roleProfile)
            ->with('success', 'Đã thêm nhiệm vụ.');
    }

    public function update(Request $request, RoleProfile $roleProfile, RoleProfileTask $task): RedirectResponse
    {
        $this->authorize('update', $roleProfile);
        $task->update($request->validate([
            'name'                => ['required', 'string', 'max:255'],
            'description'         => ['nullable', 'string', 'max:20000'],
            'expected_output'     => ['nullable', 'string', 'max:20000'],
            'evaluation_criteria' => ['nullable', 'string', 'max:20000'],
        ]));

        return redirect()->route('backend.role-profiles.edit', $roleProfile)->with('success', 'Đã lưu nhiệm vụ.');
    }

    public function destroy(RoleProfile $roleProfile, RoleProfileTask $task, DestroyRoleProfileTaskAction $action): RedirectResponse
    {
        $this->authorize('update', $roleProfile);

        $action->handle($task);

        return redirect()->route('backend.role-profiles.edit', $roleProfile)
            ->with('success', 'Đã xóa nhiệm vụ.');
    }
}
