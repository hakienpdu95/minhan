<?php

namespace Modules\RoleProfile\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Shared\Tenancy\Models\Organization;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Modules\RoleProfile\Actions\DestroyRoleProfileAction;
use Modules\RoleProfile\Actions\StoreRoleProfileAction;
use Modules\RoleProfile\Actions\UpdateRoleProfileAction;
use Modules\RoleProfile\Data\StoreRoleProfileData;
use Modules\RoleProfile\Data\UpdateRoleProfileData;
use Modules\RoleProfile\Enums\RoleProfileStatus;
use Modules\RoleProfile\Models\JobPosition;
use Modules\RoleProfile\Models\RoleProfile;

class RoleProfileController extends Controller
{
    public function __construct()
    {
        $this->authorizeResource(RoleProfile::class, 'role_profile');
    }

    public function index(Request $request)
    {
        $isGlobalManager = $request->user()->can('cfm.full');
        $organizations   = $isGlobalManager ? Organization::active()->orderBy('name')->get(['id', 'name']) : collect();
        $statuses        = collect(RoleProfileStatus::cases())->map(fn ($s) => ['value' => $s->value, 'text' => $s->label()])->all();

        return view('roleprofile::role-profiles.index', compact('statuses', 'organizations', 'isGlobalManager'));
    }

    public function create(Request $request)
    {
        $isGlobalManager = $request->user()->can('cfm.full');
        $organizations   = $isGlobalManager ? Organization::active()->orderBy('name')->get(['id', 'name']) : collect();
        $jobPositions    = $isGlobalManager
            ? JobPosition::orderBy('name')->get(['id', 'name'])
            : JobPosition::query()
                ->where(fn ($q) => $q->whereNull('organization_id')->orWhere('organization_id', $request->user()->organization_id))
                ->orderBy('name')
                ->get(['id', 'name']);
        $statuses = collect(RoleProfileStatus::cases())->map(fn ($s) => ['value' => $s->value, 'text' => $s->label()])->all();

        return view('roleprofile::role-profiles.create', compact('organizations', 'jobPositions', 'statuses', 'isGlobalManager'));
    }

    public function store(Request $request, StoreRoleProfileAction $action): RedirectResponse
    {
        $data = StoreRoleProfileData::validateAndCreate($request->all());

        if ($request->user()->can('cfm.full') && $data->organization_id === null) {
            throw ValidationException::withMessages([
                'organization_id' => 'Vui lòng chọn tổ chức.',
            ]);
        }

        $roleProfile = $action->handle($request->user(), $data);

        return redirect()->route('backend.role-profiles.edit', $roleProfile)
            ->with('success', 'Hồ sơ vị trí phiên bản "' . $roleProfile->version . '" đã được tạo thành công.');
    }

    public function edit(RoleProfile $roleProfile)
    {
        $roleProfile->load(['organization:id,name', 'jobPosition:id,name', 'tasks', 'competencies']);
        $statuses = collect(RoleProfileStatus::cases())->map(fn ($s) => ['value' => $s->value, 'text' => $s->label()])->all();

        return view('roleprofile::role-profiles.edit', compact('roleProfile', 'statuses'));
    }

    public function update(Request $request, RoleProfile $roleProfile, UpdateRoleProfileAction $action): RedirectResponse
    {
        $data = UpdateRoleProfileData::validateAndCreate($request->all());
        $action->handle($roleProfile, $data);

        return redirect()->route('backend.role-profiles.edit', $roleProfile)
            ->with('success', 'Cập nhật hồ sơ vị trí thành công.');
    }

    public function destroy(RoleProfile $roleProfile, DestroyRoleProfileAction $action): RedirectResponse
    {
        $version = $action->handle($roleProfile);

        return redirect()->route('backend.role-profiles.index')
            ->with('success', 'Đã xóa hồ sơ vị trí phiên bản "' . $version . '".');
    }
}
