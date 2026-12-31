<?php

namespace Modules\RoleProfile\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Shared\Tenancy\Models\Organization;
use App\Support\AreaScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Modules\RoleProfile\Actions\DestroyJobPositionAction;
use Modules\RoleProfile\Actions\StoreJobPositionAction;
use Modules\RoleProfile\Actions\UpdateJobPositionAction;
use Modules\RoleProfile\Data\StoreJobPositionData;
use Modules\RoleProfile\Data\UpdateJobPositionData;
use Modules\RoleProfile\Enums\JobPositionStatus;
use Modules\RoleProfile\Models\JobCategory;
use Modules\RoleProfile\Enums\RoleProfileStatus;
use Modules\RoleProfile\Models\JobPosition;

class JobPositionController extends Controller
{
    public function __construct()
    {
        $this->authorizeResource(JobPosition::class, 'job_position');
    }

    public function index(Request $request)
    {
        $isGlobalManager = AreaScope::allOrganizations($request->user());
        $organizations   = $isGlobalManager ? Organization::active()->orderBy('name')->get(['id', 'name']) : collect();
        $statuses        = collect(JobPositionStatus::cases())->map(fn ($s) => ['value' => $s->value, 'text' => $s->label()])->all();

        return view('roleprofile::job-positions.index', compact('statuses', 'organizations', 'isGlobalManager'));
    }

    public function create(Request $request)
    {
        $isGlobalManager = AreaScope::allOrganizations($request->user());
        $organizations   = $isGlobalManager ? Organization::active()->orderBy('name')->get(['id', 'name']) : collect();
        $statuses        = collect(JobPositionStatus::cases())->map(fn ($s) => ['value' => $s->value, 'text' => $s->label()])->all();
        $jobCategories   = JobCategory::whereIn('level_depth', JobCategory::ASSIGNABLE_LEVELS)->orderBy('code')->get(['code', 'name', 'administrative_skill_level']);

        return view('roleprofile::job-positions.create', compact('organizations', 'statuses', 'isGlobalManager', 'jobCategories'));
    }

    public function store(Request $request, StoreJobPositionAction $action): RedirectResponse
    {
        $data       = StoreJobPositionData::validateAndCreate($request->all());
        $jobPosition = $action->handle($request->user(), $data);

        return redirect()->route('backend.role-profiles.create', ['job_position_id' => $jobPosition->id])
            ->with('success', 'Vị trí "' . $jobPosition->name . '" đã được tạo thành công. Tiếp theo, thiết lập Hồ sơ vị trí cho chức danh này.');
    }

    /** Trang của một vị trí: mô tả lấy từ hồ sơ đang dùng, việc còn thiếu, và form sửa. */
    public function edit(Request $request, JobPosition $jobPosition)
    {
        $jobPosition->load(['organization:id,name', 'jobCategory:id,code,name,administrative_skill_level']);
        $statuses      = collect(JobPositionStatus::cases())->map(fn ($s) => ['value' => $s->value, 'text' => $s->label()])->all();
        // Giữ nhóm nghề hiện tại trong danh sách dù ở cấp 1-3, để form không âm thầm xóa liên kết cũ.
        $jobCategories = JobCategory::whereIn('level_depth', JobCategory::ASSIGNABLE_LEVELS)
            ->when($jobPosition->job_category_id, fn ($q, $id) => $q->orWhere('id', $id))
            ->orderBy('code')->get(['code', 'name', 'administrative_skill_level']);

        // Bản đang hiệu lực trước, rồi bản nháp, cuối cùng là bản đã thu hồi; cùng loại thì bản mới nhất.
        $order    = [RoleProfileStatus::Active, RoleProfileStatus::Draft, RoleProfileStatus::Retired];
        $profiles = $jobPosition->roleProfiles()->with('organization:id,name')
            ->when(! AreaScope::allOrganizations($request->user()), fn ($q) => $q->where('organization_id', $request->user()->organization_id))
            ->latest()->latest('id')->get()->sortBy(fn ($profile) => array_search($profile->status, $order, true))->values();
        $profile  = $profiles->first();

        return view('roleprofile::job-positions.edit', compact('jobPosition', 'statuses', 'jobCategories') + [
            'profile' => $profile?->load(['organization:id,name', 'tasks', 'competencies.competency:id,code,name', 'issues' => fn ($q) => $q->open()]),
            'others'  => $profiles->skip(1)->values(),
            'holders' => $jobPosition->memberships()->activeNow()->distinct()->count('person_id'),
            'inUse'   => $jobPosition->usage(),
        ]);
    }

    public function update(Request $request, JobPosition $jobPosition, UpdateJobPositionAction $action): RedirectResponse
    {
        $data = UpdateJobPositionData::validateAndCreate($request->all());
        $action->handle($jobPosition, $data);

        return redirect()->route('backend.job-positions.edit', $jobPosition)
            ->with('success', 'Đã lưu thông tin vị trí.');
    }

    public function destroy(JobPosition $jobPosition, DestroyJobPositionAction $action): RedirectResponse
    {
        $name = $action->handle($jobPosition);

        return redirect()->route('backend.job-positions.index')
            ->with('success', 'Đã xóa vị trí "' . $name . '".');
    }
}
