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

        $data = StoreRoleProfileCompetencyData::validateAndCreate($request->all());
        $action->handle($roleProfile, $data);

        return redirect()->route('backend.role-profiles.edit', $roleProfile)
            ->with('success', 'Đã thêm yêu cầu năng lực.');
    }

    public function destroy(RoleProfile $roleProfile, RoleProfileCompetency $competency, DestroyRoleProfileCompetencyAction $action): RedirectResponse
    {
        $this->authorize('update', $roleProfile);

        $action->handle($competency);

        return redirect()->route('backend.role-profiles.edit', $roleProfile)
            ->with('success', 'Đã xóa yêu cầu năng lực.');
    }
}
