<?php

namespace Modules\RoleProfile\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\ForeignLanguageCertificate;
use App\Shared\Tenancy\Models\Organization;
use App\Support\AreaScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Modules\RoleProfile\Actions\ChangeRoleProfileFrameworkAction;
use Modules\RoleProfile\Actions\DestroyRoleProfileAction;
use Modules\RoleProfile\Actions\StoreRoleProfileAction;
use Modules\RoleProfile\Actions\UpdateRoleProfileAction;
use Modules\RoleProfile\Data\StoreRoleProfileData;
use Modules\RoleProfile\Data\UpdateRoleProfileData;
use Modules\RoleProfile\Enums\RoleProfileStatus;
use Modules\RoleProfile\Models\JobCategory;
use Modules\RoleProfile\Models\RoleProfile;
use Modules\RoleProfile\Models\RoleProfileIssue;
use Modules\RoleProfile\Support\ProfileChanges;
use Modules\RoleProfile\Support\ProfileContent;
use Modules\RoleProfile\Support\SelectableCompetencies;

class RoleProfileController extends Controller
{
    public function __construct()
    {
        $this->authorizeResource(RoleProfile::class, 'role_profile');
    }

    public function index(Request $request)
    {
        $isGlobalManager = AreaScope::allOrganizations($request->user());
        $organizations   = $isGlobalManager ? Organization::active()->orderBy('name')->get(['id', 'name']) : collect();
        $statuses        = collect(RoleProfileStatus::cases())->map(fn ($s) => ['value' => $s->value, 'text' => $s->label()])->all();

        return view('roleprofile::role-profiles.index', compact('statuses', 'organizations', 'isGlobalManager'));
    }

    public function create(Request $request)
    {
        $isGlobalManager = AreaScope::allOrganizations($request->user());
        $organizations   = $isGlobalManager ? Organization::active()->orderBy('name')->get(['id', 'name']) : collect();

        return view('roleprofile::role-profiles.create', compact('organizations', 'isGlobalManager') + ['frameworks' => SelectableCompetencies::options($isGlobalManager ? (old('organization_id') ?: null) : auth()->user()->organization_id)]);
    }

    public function store(Request $request, StoreRoleProfileAction $action): RedirectResponse
    {
        $data = StoreRoleProfileData::validateAndCreate(
            $this->nullifyEmpty($request->all(), ['organization_id', 'copy_from'])
        );

        if (AreaScope::allOrganizations($request->user()) && $data->organization_id === null) {
            throw ValidationException::withMessages([
                'organization_id' => 'Vui lòng chọn tổ chức.',
            ]);
        }

        $roleProfile = $action->handle($request->user(), $data);

        $copied = $roleProfile->competencies()->count();

        return redirect()->to(route('backend.role-profiles.edit', $roleProfile) . ($copied ? '#nang-luc' : ''))
            ->with('success', $copied ? "Đã tạo bản nháp với {$copied} năng lực sao chép. Hãy chỉnh lại mức cho đúng vị trí này." : "Đã tạo bản nháp phiên bản {$roleProfile->version}.");
    }

    public function edit(RoleProfile $roleProfile)
    {
        $roleProfile->load(['source', 'creator:id,name', 'organization:id,name', 'jobPosition:id,name,code', 'tasks', 'issues.resolver:id,name',
            'competencies.competency' => fn ($q) => $q->with(['domain:id,name', 'versions.proficiencyLevels'])->withExists(['versions as in_force' => fn ($v) => $v->where('status', 'active')]),
            'requirements.confirmer:id,name', 'requirements.academicMajor', 'requirements.languageCertificate', 'requirements.jobCategory']);

        $frameworks = SelectableCompetencies::frameworks($roleProfile);
        $standards  = SelectableCompetencies::for($roleProfile, $frameworks)->whereNotIn('id', $roleProfile->competencies->pluck('competency_id')->filter())
            ->with('domain:id,name')->orderBy('code')->get()->groupBy('domain.name');

        // Số hồ sơ có cùng một lỗi, để xử lý một lần.
        $repeated = RoleProfileIssue::open()->has('roleProfile')->whereIn('issue_key', $roleProfile->issues->pluck('issue_key'))->groupBy('issue_key')->selectRaw('issue_key, COUNT(*) AS total')->pluck('total', 'issue_key');

        $versions = RoleProfile::where(['organization_id' => $roleProfile->organization_id, 'job_position_id' => $roleProfile->job_position_id])->orderByDesc('version_no')->get(['id', 'version_no', 'status']);

        $options  = $roleProfile->isDraft() ? SelectableCompetencies::options($roleProfile->organization_id) : collect();

        return view('roleprofile::role-profiles.edit', compact('roleProfile', 'frameworks', 'standards', 'repeated', 'versions') + [
            'draft'        => $versions->firstWhere('status', RoleProfileStatus::Draft),
            'base'         => RoleProfile::issued($versions),
            'changes'      => $roleProfile->source ? ProfileChanges::between(ProfileContent::of($roleProfile->source), ProfileContent::of($roleProfile)) : null,
            'nextNo'       => (int) RoleProfile::withTrashed()->where($roleProfile->only(['organization_id', 'job_position_id']))->max('version_no') + 1,
            'options'      => $options,
            'outside'      => $options->mapWithKeys(fn ($item) => [$item->code => SelectableCompetencies::outside($roleProfile, $item->code)->pluck('competency_label')]),
            'certificates' => ForeignLanguageCertificate::where('is_active', true)->orderBy('language')->orderBy('certificate_name')->get(),
            'jobs'         => JobCategory::whereIn('level_depth', JobCategory::ASSIGNABLE_LEVELS)->orderBy('code')->get(['id', 'code', 'name']),
        ]);
    }

    public function update(Request $request, RoleProfile $roleProfile, UpdateRoleProfileAction $action): RedirectResponse
    {
        // Tab Mô tả và tab Ban hành gửi riêng từng phần; trường không gửi lên thì giữ nguyên.
        $current = ['status' => $roleProfile->status->value, 'effective_from' => $roleProfile->effective_from?->toDateTimeString(), 'effective_to' => $roleProfile->effective_to?->toDateTimeString()]
            + $roleProfile->only('responsibility_scope');
        $before   = $roleProfile->status;
        $replaced = $action->handle($roleProfile, UpdateRoleProfileData::validateAndCreate($request->all() + $current));

        return redirect()->to(route('backend.role-profiles.edit', $roleProfile) . ($request->has('status') ? '#ban-hanh' : '#mo-ta'))
            ->with('success', match (true) {
                $roleProfile->status === $before => 'Đã lưu hồ sơ vị trí.',
                $replaced->isNotEmpty()          => "Phiên bản {$roleProfile->version} đã có hiệu lực. Đã thu hồi phiên bản {$replaced->pluck('version')->implode(', ')}.",
                default                          => "Phiên bản {$roleProfile->version}: " . mb_strtolower($roleProfile->status->label()) . '.',
            });
    }

    public function framework(Request $request, RoleProfile $roleProfile, ChangeRoleProfileFrameworkAction $action): RedirectResponse
    {
        $this->authorize('update', $roleProfile);
        $data    = $request->validate(['framework_code' => StoreRoleProfileData::frameworkRules($roleProfile->organization_id), 'remove' => ['nullable', 'integer']], StoreRoleProfileData::messages());
        $removed = $action->handle($roleProfile, $data['framework_code'], (int) ($data['remove'] ?? 0));

        return redirect()->to(route('backend.role-profiles.edit', $roleProfile) . '#nang-luc')
            ->with('success', $removed ? "Đã đổi khung và gỡ {$removed} năng lực của khung cũ. Hãy thêm năng lực theo khung mới." : 'Đã lưu khung năng lực của hồ sơ.');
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
