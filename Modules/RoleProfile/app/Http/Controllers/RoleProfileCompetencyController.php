<?php

namespace Modules\RoleProfile\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Modules\RoleProfile\Actions\DestroyRoleProfileCompetencyAction;
use Modules\RoleProfile\Actions\StoreRoleProfileCompetencyAction;
use Modules\RoleProfile\Data\StoreRoleProfileCompetencyData;
use Modules\RoleProfile\Models\RoleProfile;
use Modules\RoleProfile\Models\RoleProfileCompetency;

class RoleProfileCompetencyController extends Controller
{
    public function store(Request $request, RoleProfile $roleProfile, StoreRoleProfileCompetencyAction $action): RedirectResponse
    {
        $this->authorize('update', $roleProfile);

        // Ô không chọn gửi lên chuỗi rỗng.
        $data = StoreRoleProfileCompetencyData::validateAndCreate(array_map(fn ($value) => $value === '' ? null : $value, $request->all()));
        $action->handle($roleProfile, $data);

        return redirect()->route('backend.role-profiles.edit', $roleProfile)
            ->with('success', 'Đã thêm yêu cầu năng lực.');
    }

    public function destroy(RoleProfile $roleProfile, RoleProfileCompetency $competency, DestroyRoleProfileCompetencyAction $action): RedirectResponse
    {
        $this->authorize('update', $roleProfile);
        abort_unless($competency->role_profile_id === $roleProfile->id, 404);

        $action->handle($competency);

        return redirect()->route('backend.role-profiles.edit', $roleProfile)
            ->with('success', 'Đã xóa yêu cầu năng lực.');
    }
}
