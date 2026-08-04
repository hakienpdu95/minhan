<?php

namespace Modules\Position\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Modules\Department\Models\Department;
use Modules\JobTitle\Models\JobTitle;
use Modules\Position\Actions\Backend\ArchivePositionAction;
use Modules\Position\Actions\Backend\StorePositionAction;
use Modules\Position\Actions\Backend\UpdatePositionAction;
use Modules\Position\Data\Requests\StorePositionData;
use Modules\Position\Data\Requests\UpdatePositionData;
use Modules\Position\Enums\PositionStatus;
use Modules\Position\Models\Position;

class PositionController extends Controller
{
    public function __construct()
    {
        $this->authorizeResource(Position::class, 'position');
    }

    public function index(Request $request)
    {
        $orgId = TenantContext::getOrganizationId();

        $positions = Position::query()
            ->with(['department:id,name', 'jobTitle:id,name', 'managerPosition:id,title'])
            ->when($request->filled('department_id'), fn ($q) => $q->where('department_id', $request->integer('department_id')))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')))
            ->orderBy('code')
            ->paginate(20)
            ->withQueryString();

        $departments = Department::where('organization_id', $orgId)->orderBy('name')->get(['id', 'name']);
        $statuses    = PositionStatus::cases();

        return view('position::index', compact('positions', 'departments', 'statuses'));
    }

    public function create()
    {
        $orgId = TenantContext::getOrganizationId();

        $departments = Department::where('organization_id', $orgId)->orderBy('name')->get(['id', 'name']);
        $jobTitles   = JobTitle::withoutTenant()->where('organization_id', $orgId)->where('is_active', true)->orderBy('name')->get(['id', 'name']);
        $managers    = Position::active()->orderBy('title')->get(['id', 'title', 'code']);
        $statuses    = PositionStatus::cases();

        return view('position::create', compact('departments', 'jobTitles', 'managers', 'statuses'));
    }

    public function store(Request $request, StorePositionAction $action): RedirectResponse
    {
        $data     = StorePositionData::validateAndCreate($request->all());
        $position = $action->handle($data);

        return redirect()->route('backend.positions.show', $position)
            ->with('success', "Đã tạo vị trí \"{$position->title}\".");
    }

    public function show(Position $position)
    {
        $position->loadMissing(['department', 'jobTitle', 'managerPosition', 'subordinatePositions']);
        $impact = app(ArchivePositionAction::class)->previewImpact($position);

        return view('position::show', compact('position', 'impact'));
    }

    public function edit(Position $position)
    {
        $orgId = TenantContext::getOrganizationId();

        $departments = Department::where('organization_id', $orgId)->orderBy('name')->get(['id', 'name']);
        $jobTitles   = JobTitle::withoutTenant()->where('organization_id', $orgId)->where('is_active', true)->orderBy('name')->get(['id', 'name']);
        $managers    = Position::active()->where('id', '!=', $position->id)->orderBy('title')->get(['id', 'title', 'code']);
        $statuses    = PositionStatus::cases();

        return view('position::edit', compact('position', 'departments', 'jobTitles', 'managers', 'statuses'));
    }

    public function update(Request $request, Position $position, UpdatePositionAction $action): RedirectResponse
    {
        $data = UpdatePositionData::validateAndCreate($request->all());
        $action->handle($position, $data);

        return redirect()->route('backend.positions.show', $position)
            ->with('success', 'Đã cập nhật vị trí.');
    }

    public function destroy(Position $position, ArchivePositionAction $action): RedirectResponse
    {
        $action->handle($position);

        return redirect()->route('backend.positions.index')
            ->with('success', "Đã lưu trữ vị trí \"{$position->title}\".");
    }
}
