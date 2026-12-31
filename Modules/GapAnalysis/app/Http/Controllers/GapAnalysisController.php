<?php

namespace Modules\GapAnalysis\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Support\AreaScope;
use App\Support\TwinConsent;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Modules\Appraisal\Models\AppraisalCycle;
use Modules\GapAnalysis\Actions\RunGapAnalysisAction;
use Modules\GapAnalysis\Models\GapAnalysis;
use Modules\GapAnalysis\Queries\ListEligiblePersonsHandler;
use Modules\GapAnalysis\Queries\ListEligiblePersonsQuery;
use Modules\GapAnalysis\Queries\ListGapAnalysesHandler;
use Modules\GapAnalysis\Queries\ListGapAnalysesQuery;
use Modules\GapAnalysis\Queries\ResolvePersonRoleProfileHandler;
use Modules\GapAnalysis\Queries\ResolvePersonRoleProfileQuery;

class GapAnalysisController extends Controller
{
    public function index(Request $request, ListGapAnalysesHandler $handler, ListEligiblePersonsHandler $personsHandler)
    {
        $this->authorize('viewAny', GapAnalysis::class);

        $cycle = $request->filled('cycle') ? AppraisalCycle::findOrFail((string) $request->query('cycle')) : null;
        $cycle && $this->authorize('view', $cycle);

        $canViewAll = AreaScope::allOrganizations($request->user());
        // Chuỗi rỗng = không khớp gì: null ở hai truy vấn dưới nghĩa là không giới hạn.
        if ($canViewAll || $request->user()->can('gap_dev.manage')) {
            $organizationId  = $canViewAll ? null : (string) $request->user()->organization_id;
            $analyses        = $handler->handle(new ListGapAnalysesQuery($cycle && $canViewAll ? $cycle->organization_id : $organizationId, personIds: $cycle?->personIds()));
            $eligiblePersons = $personsHandler->handle(new ListEligiblePersonsQuery($organizationId));
        } else {
            // Người chỉ có quyền xem của mình không được thấy báo cáo hay tên của người khác.
            $analyses        = $handler->handle(new ListGapAnalysesQuery(personId: (string) $request->user()->person?->id));
            $eligiblePersons = collect();
        }

        return view('gapanalysis::reports.index', compact('analyses', 'eligiblePersons', 'cycle'));
    }

    public function run(
        Request $request,
        ResolvePersonRoleProfileHandler $resolveHandler,
        RunGapAnalysisAction $action,
    ): RedirectResponse {
        $this->authorize('create', GapAnalysis::class);

        $canManageAll = $request->user()->can('gap_dev.manage');
        $personId = $canManageAll
            ? (string) $request->input('person_id')
            : $request->user()->person?->id;

        if ($personId === null || $personId === '') {
            return back()->withErrors(['error' => 'Không xác định được nhân sự để chạy phân tích.']);
        }

        // Quản lý tổ chức chỉ chạy cho người đang thuộc tổ chức mình; chạy lại sẽ thay thế báo cáo cũ của người đó.
        $manageAll = AreaScope::allOrganizations($request->user());
        abort_if($canManageAll && ! $manageAll && ! \App\Models\Membership::where('person_id', $personId)
            ->where('organization_id', (string) $request->user()->organization_id)->activeNow()->exists(), 403);

        $person = \App\Models\Person::find($personId);
        $roleProfile = $person !== null ? $resolveHandler->handle(new ResolvePersonRoleProfileQuery($person->id, $manageAll ? null : ($canManageAll ? $request->user()->organization_id : $request->user()->current_organization_id))) : null;

        if ($person === null || $roleProfile === null) {
            return back()->withErrors(['error' => 'Không tự xác định được Hồ sơ vị trí đang hiệu lực cho nhân sự này — cần gán vị trí cho người này trong tổ chức trước.']);
        }

        $analysis = $action->handle($person, $roleProfile);

        return redirect()->route('backend.gap-analyses.show', $analysis)
            ->with('success', 'Đã chạy phân tích khoảng cách năng lực.');
    }

    public function show(Request $request, GapAnalysis $gap_analysis)
    {
        $this->authorize('view', $gap_analysis);
        TwinConsent::assertReadable($request->user(), $gap_analysis->person_id, $gap_analysis->roleProfile->organization_id);

        $gap_analysis->load([
            'person',
            'roleProfile.jobPosition',
            'items.roleProfileCompetency.competency',
            'items.currentSnapshot.proficiencyLevel',
            'items.missingRequirements.criterion',
        ]);

        $isSubjectViewer = $request->user()->person !== null
            && $request->user()->person->owns($gap_analysis->person_id);

        return view('gapanalysis::reports.show', ['analysis' => $gap_analysis, 'isSubjectViewer' => $isSubjectViewer]);
    }
}
