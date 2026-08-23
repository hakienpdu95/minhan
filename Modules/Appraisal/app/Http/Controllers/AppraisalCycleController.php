<?php

namespace Modules\Appraisal\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Shared\Tenancy\Models\Organization;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Modules\Appraisal\Actions\DestroyAppraisalCycleAction;
use Modules\Appraisal\Actions\StoreAppraisalCycleAction;
use Modules\Appraisal\Data\StoreAppraisalCycleData;
use Modules\Appraisal\Enums\AppraisalCycleStatus;
use Modules\Appraisal\Models\AppraisalCycle;
use Modules\Appraisal\Queries\ListCycleDashboardHandler;
use Modules\Appraisal\Queries\ListCycleDashboardQuery;
use Modules\Appraisal\Queries\GetSubjectCycleScoreMatrixHandler;
use Modules\Appraisal\Queries\GetSubjectCycleScoreMatrixQuery;
use Modules\Appraisal\Queries\ListEligibleSubjectsHandler;
use Modules\Appraisal\Queries\ListEligibleSubjectsQuery;
use Modules\Appraisal\Queries\ResolveSubjectRoleProfileHandler;
use Modules\Appraisal\Queries\ResolveSubjectRoleProfileQuery;
use Modules\Campaign\Enums\CampaignStatus;
use Modules\Campaign\Models\PilotCampaign;
use Modules\CompetencyFramework\Models\CompetencyFramework;
use Modules\RoleProfile\Models\RoleProfile;
use App\Models\Person;

class AppraisalCycleController extends Controller
{
    public function __construct()
    {
        $this->authorizeResource(AppraisalCycle::class, 'appraisal_cycle');
    }

    public function index(Request $request)
    {
        $canManageAll = $request->user()->can('appraisal.manage');

        $countQuery = AppraisalCycle::query();
        if (! $canManageAll) {
            $countQuery->where('organization_id', $request->user()->organization_id);
        }

        $counts = $countQuery->selectRaw(
            'COUNT(*) as total_all,
             SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as total_active,
             SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as total_completed',
            [AppraisalCycleStatus::Active->value, AppraisalCycleStatus::Completed->value]
        )->first();

        $totalAll       = (int) ($counts->total_all ?? 0);
        $totalActive    = (int) ($counts->total_active ?? 0);
        $totalCompleted = (int) ($counts->total_completed ?? 0);

        $organizations = $canManageAll ? Organization::active()->orderBy('name')->get(['id', 'name']) : collect();
        $statuses      = collect(AppraisalCycleStatus::cases())->map(fn ($s) => ['value' => $s->value, 'text' => $s->label()])->all();

        return view('appraisal::cycles.index', compact(
            'totalAll', 'totalActive', 'totalCompleted', 'organizations', 'statuses', 'canManageAll'
        ));
    }

    public function create(Request $request)
    {
        $isGlobalManager = $request->user()->can('appraisal.manage');
        $organizations   = $isGlobalManager ? Organization::active()->orderBy('name')->get(['id', 'name']) : collect();
        $initialCampaigns = $isGlobalManager
            ? collect()
            : $this->activeCampaignsFor($request->user()->organization_id);

        return view('appraisal::cycles.create', compact('isGlobalManager', 'organizations', 'initialCampaigns'));
    }

    public function campaignsForOrganization(Request $request)
    {
        $this->authorize('create', AppraisalCycle::class);

        $organizationId = $request->query('organization_id') ?: null;

        return response()->json(['campaigns' => $this->activeCampaignsFor($organizationId)]);
    }

    private function activeCampaignsFor(?string $organizationId)
    {
        return PilotCampaign::query()
            ->where('status', CampaignStatus::Active->value)
            ->where(function ($q) use ($organizationId) {
                $q->whereNull('organization_id');
                if ($organizationId !== null) {
                    $q->orWhere('organization_id', $organizationId);
                }
            })
            ->orderBy('name')
            ->get(['id', 'name']);
    }

    public function store(Request $request, StoreAppraisalCycleAction $action): RedirectResponse
    {
        $data = StoreAppraisalCycleData::validateAndCreate($request->all());

        try {
            $cycle = $action->handle($request->user(), $data);
        } catch (\DomainException $e) {
            return back()->withInput()->withErrors(['error' => $e->getMessage()]);
        }

        return redirect()->route('backend.appraisal-cycles.edit', $cycle)
            ->with('success', 'Đã tạo đợt đánh giá "' . $cycle->name . '".');
    }

    public function edit(AppraisalCycle $appraisal_cycle, ListEligibleSubjectsHandler $handler)
    {
        $appraisal_cycle->load(['campaign', 'assignments.subject', 'assignments.assessor', 'assignments.roleProfile.jobPosition', 'assignments.form']);

        $eligibleSubjects = $handler->handle(new ListEligibleSubjectsQuery($appraisal_cycle));
        $roleProfiles     = RoleProfile::query()->where('organization_id', $appraisal_cycle->organization_id)->with('jobPosition')->get();
        $frameworks       = CompetencyFramework::query()->where('status', 'active')->get();

        return view('appraisal::cycles.edit', [
            'cycle'            => $appraisal_cycle,
            'eligibleSubjects' => $eligibleSubjects,
            'roleProfiles'     => $roleProfiles,
            'frameworks'       => $frameworks,
        ]);
    }

    public function dashboard(AppraisalCycle $appraisal_cycle, ListCycleDashboardHandler $handler)
    {
        $this->authorize('view', $appraisal_cycle);

        $data = $handler->handle(new ListCycleDashboardQuery($appraisal_cycle));

        return view('appraisal::cycles.dashboard', [
            'cycle'              => $appraisal_cycle,
            'matrix'             => $data['matrix'],
            'overdue'            => $data['overdue'],
            'insufficientStats'  => $data['insufficient_stats'],
        ]);
    }

    public function subjectDashboard(AppraisalCycle $appraisal_cycle, Person $person, GetSubjectCycleScoreMatrixHandler $handler)
    {
        $this->authorize('view', $appraisal_cycle);

        $data = $handler->handle(new GetSubjectCycleScoreMatrixQuery($appraisal_cycle, $person));

        return view('appraisal::cycles.subject-dashboard', [
            'cycle'         => $appraisal_cycle,
            'person'        => $person,
            'roleProfile'   => $data['roleProfile'],
            'rows'          => $data['rows'],
            'overallScore'  => $data['overallScore'],
            'attainmentPct' => $data['attainmentPct'],
        ]);
    }

    public function resolveSubjectRoleProfile(Request $request, AppraisalCycle $appraisal_cycle, ResolveSubjectRoleProfileHandler $handler)
    {
        $this->authorize('view', $appraisal_cycle);

        $personId = (string) $request->query('person_id');

        if ($personId === '') {
            return response()->json(['resolved' => null, 'reason' => null]);
        }

        return response()->json($handler->handle(new ResolveSubjectRoleProfileQuery($appraisal_cycle, $personId)));
    }

    public function destroy(AppraisalCycle $appraisal_cycle, DestroyAppraisalCycleAction $action): RedirectResponse
    {
        $name = $action->handle($appraisal_cycle);

        return redirect()->route('backend.appraisal-cycles.index')
            ->with('success', 'Đã xóa đợt đánh giá "' . $name . '".');
    }
}
