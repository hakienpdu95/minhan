<?php

namespace Modules\RoleProfile\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Modules\RoleProfile\Actions\DestroyRoleProfileCompetencyAction;
use Modules\RoleProfile\Actions\StoreRoleProfileCompetencyAction;
use Modules\RoleProfile\Actions\UpdateRoleProfileCompetencyAction;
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

        return redirect()->to(route('backend.role-profiles.edit', $roleProfile) . '#nang-luc')
            ->with('success', 'Đã thêm yêu cầu năng lực.');
    }

    public function update(Request $request, RoleProfile $roleProfile, RoleProfileCompetency $competency, UpdateRoleProfileCompetencyAction $action): RedirectResponse
    {
        $this->authorize('update', $roleProfile);

        $data = $request->validate([
            'min_level'    => ['required', 'integer', 'between:1,5'],
            'target_level' => ['required', 'integer', 'between:1,5', 'gte:min_level'],
            'is_mandatory' => ['required', 'boolean'],
        ], StoreRoleProfileCompetencyData::messages());
        $before = $competency->levelRange();
        $action->handle($competency, ['min_level' => (int) $data['min_level'], 'target_level' => (int) $data['target_level'], 'is_mandatory' => (bool) $data['is_mandatory']]);
        $name = $competency->competency?->name ?? $competency->competency_label;

        return redirect()->to(route('backend.role-profiles.edit', $roleProfile) . '#nang-luc')
            ->with('success', $before === $competency->levelRange() ? "Đã lưu yêu cầu \"{$name}\"." : "Đã đổi mức \"{$name}\": từ {$before} sang {$competency->levelRange()}.");
    }

    public function destroy(RoleProfile $roleProfile, RoleProfileCompetency $competency, DestroyRoleProfileCompetencyAction $action): RedirectResponse
    {
        $this->authorize('update', $roleProfile);
        abort_unless($competency->role_profile_id === $roleProfile->id, 404);

        $action->handle($competency);

        return redirect()->to(route('backend.role-profiles.edit', $roleProfile) . '#nang-luc')
            ->with('success', 'Đã xóa yêu cầu năng lực.');
    }
}
