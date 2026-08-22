<?php

namespace Modules\RoleProfile\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Shared\Tenancy\Models\Organization;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Modules\RoleProfile\Actions\DestroyJobPositionAction;
use Modules\RoleProfile\Actions\StoreJobPositionAction;
use Modules\RoleProfile\Actions\UpdateJobPositionAction;
use Modules\RoleProfile\Data\StoreJobPositionData;
use Modules\RoleProfile\Data\UpdateJobPositionData;
use Modules\RoleProfile\Enums\JobPositionStatus;
use Modules\RoleProfile\Models\JobCategory;
use Modules\RoleProfile\Models\JobPosition;
use Modules\RoleProfile\Queries\ListJobPositionsHandler;
use Modules\RoleProfile\Queries\ListJobPositionsQuery;

class JobPositionController extends Controller
{
    public function __construct()
    {
        $this->authorizeResource(JobPosition::class, 'job_position');
    }

    public function index(Request $request, ListJobPositionsHandler $handler)
    {
        $isGlobalManager = $request->user()->can('cfm.full');

        $query = new ListJobPositionsQuery(
            page:           max(1, $request->integer('page', 1)),
            perPage:        min(100, max(5, $request->integer('size', 25))),
            sortField:      (string) $request->input('sort', 'created_at'),
            sortDir:        (string) $request->input('dir', 'desc'),
            search:         $request->input('search'),
            organizationId: $isGlobalManager ? $request->integer('organization_id') ?: null : $request->user()->organization_id,
            status:         $request->input('status'),
        );

        $jobPositions = $handler->handle($query);
        $statuses     = collect(JobPositionStatus::cases())->map(fn ($s) => ['value' => $s->value, 'text' => $s->label()])->all();

        return view('roleprofile::job-positions.index', compact('jobPositions', 'statuses', 'isGlobalManager'));
    }

    public function create(Request $request)
    {
        $isGlobalManager = $request->user()->can('cfm.full');
        $organizations   = $isGlobalManager ? Organization::active()->orderBy('name')->get(['id', 'name']) : collect();
        $statuses        = collect(JobPositionStatus::cases())->map(fn ($s) => ['value' => $s->value, 'text' => $s->label()])->all();
        $jobCategories   = JobCategory::orderBy('code')->get(['code', 'name']);

        return view('roleprofile::job-positions.create', compact('organizations', 'statuses', 'isGlobalManager', 'jobCategories'));
    }

    public function store(Request $request, StoreJobPositionAction $action): RedirectResponse
    {
        $data       = StoreJobPositionData::validateAndCreate($request->all());
        $jobPosition = $action->handle($request->user(), $data);

        return redirect()->route('backend.job-positions.edit', $jobPosition)
            ->with('success', 'Vị trí "' . $jobPosition->name . '" đã được tạo thành công.');
    }

    public function edit(JobPosition $jobPosition)
    {
        $jobPosition->load(['organization:id,name', 'jobCategory:id,code,name']);
        $statuses      = collect(JobPositionStatus::cases())->map(fn ($s) => ['value' => $s->value, 'text' => $s->label()])->all();
        $jobCategories = JobCategory::orderBy('code')->get(['code', 'name']);

        return view('roleprofile::job-positions.edit', compact('jobPosition', 'statuses', 'jobCategories'));
    }

    public function update(Request $request, JobPosition $jobPosition, UpdateJobPositionAction $action): RedirectResponse
    {
        $data = UpdateJobPositionData::validateAndCreate($request->all());
        $action->handle($jobPosition, $data);

        return redirect()->route('backend.job-positions.edit', $jobPosition)
            ->with('success', 'Cập nhật vị trí thành công.');
    }

    public function destroy(JobPosition $jobPosition, DestroyJobPositionAction $action): RedirectResponse
    {
        $name = $action->handle($jobPosition);

        return redirect()->route('backend.job-positions.index')
            ->with('success', 'Đã xóa vị trí "' . $name . '".');
    }
}
