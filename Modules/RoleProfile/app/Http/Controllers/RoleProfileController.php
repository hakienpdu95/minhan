<?php

namespace Modules\RoleProfile\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\ForeignLanguageCertificate;
use App\Models\User;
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
use Modules\RoleProfile\Models\JobCategory;
use Modules\RoleProfile\Models\JobPosition;
use Modules\RoleProfile\Models\RoleProfile;
use Modules\RoleProfile\Models\RoleProfileIssue;
use Modules\RoleProfile\Support\SelectableCompetencies;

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
            ? JobPosition::assignable()->orderBy('name')->get(['id', 'name'])
            : JobPosition::assignable()
                ->where(fn ($q) => $q->whereNull('organization_id')->orWhere('organization_id', $request->user()->organization_id))
                ->orderBy('name')
                ->get(['id', 'name']);
        $statuses  = collect(RoleProfileStatus::cases())->map(fn ($s) => ['value' => $s->value, 'text' => $s->label()])->all();
        $approvers = $isGlobalManager
            ? User::orderBy('name')->get(['id', 'name'])
            : User::where('organization_id', $request->user()->organization_id)->orderBy('name')->get(['id', 'name']);

        return view('roleprofile::role-profiles.create', compact('organizations', 'jobPositions', 'statuses', 'approvers', 'isGlobalManager'));
    }

    public function store(Request $request, StoreRoleProfileAction $action): RedirectResponse
    {
        $data = StoreRoleProfileData::validateAndCreate(
            $this->nullifyEmpty($request->all(), ['organization_id', 'review_cycle_months', 'approver_id'])
        );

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
        $roleProfile->load(['organization:id,name', 'jobPosition:id,name,code', 'approver:id,name', 'tasks', 'competencies', 'issues.resolver:id,name',
            'requirements.confirmer:id,name', 'requirements.academicMajor', 'requirements.languageCertificate', 'requirements.jobCategory']);
        $statuses  = collect(RoleProfileStatus::cases())->map(fn ($s) => ['value' => $s->value, 'text' => $s->label()])->all();
        $approvers = User::where('organization_id', $roleProfile->organization_id)->orderBy('name')->get(['id', 'name']);

        $standards = SelectableCompetencies::for($roleProfile->organization_id)->whereNotIn('id', $roleProfile->competencies->pluck('competency_id')->filter())
            ->with('domain:id,name')->withExists(['versions as in_force' => fn ($q) => $q->where('status', 'active')])->orderBy('code')->get()->groupBy('domain.name');

        // Số hồ sơ có cùng một lỗi, để xử lý một lần.
        $repeated = RoleProfileIssue::open()->has('roleProfile')->whereIn('issue_key', $roleProfile->issues->pluck('issue_key'))->groupBy('issue_key')->selectRaw('issue_key, COUNT(*) AS total')->pluck('total', 'issue_key');

        return view('roleprofile::role-profiles.edit', compact('roleProfile', 'statuses', 'approvers', 'standards', 'repeated') + [
            'certificates' => ForeignLanguageCertificate::where('is_active', true)->orderBy('language')->orderBy('certificate_name')->get(),
            'jobs'         => JobCategory::whereIn('level_depth', JobCategory::ASSIGNABLE_LEVELS)->orderBy('code')->get(['id', 'code', 'name']),
        ]);
    }

    public function update(Request $request, RoleProfile $roleProfile, UpdateRoleProfileAction $action): RedirectResponse
    {
        $data = UpdateRoleProfileData::validateAndCreate(
            $this->nullifyEmpty($request->all(), ['review_cycle_months', 'approver_id'])
        );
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

    private function nullifyEmpty(array $payload, array $keys): array
    {
        foreach ($keys as $key) {
            if (($payload[$key] ?? null) === '') {
                $payload[$key] = null;
            }
        }

        return $payload;
    }
}
