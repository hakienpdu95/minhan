<?php

namespace Modules\Appraisal\Http\Controllers;

use App\Http\Controllers\Backend\Concerns\ListsRecords;
use App\Http\Controllers\Controller;
use App\Models\Person;
use App\Shared\Tenancy\Models\Organization;
use App\Support\AreaScope;
use App\Support\Navigation;
use App\Support\TwinConsent;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Modules\Appraisal\Actions\DestroyAppraisalCycleAction;
use Modules\Appraisal\Actions\StoreAppraisalCycleAction;
use Modules\Appraisal\Actions\UpdateAppraisalCycleAction;
use Modules\Appraisal\Data\StoreAppraisalCycleData;
use Modules\Appraisal\Enums\AppraisalCycleStatus;
use Modules\Appraisal\Models\AppraisalAssignment;
use Modules\Appraisal\Models\AppraisalCriterionResult;
use Modules\Appraisal\Models\AppraisalCycle;
use Modules\Appraisal\Queries\GetSubjectCycleScoreMatrixHandler;
use Modules\Appraisal\Queries\GetSubjectCycleScoreMatrixQuery;
use Modules\Appraisal\Services\CompetencyScorer;
use Modules\Appraisal\Support\AppraisalReadiness;
use Modules\Appraisal\Support\CycleCandidates;
use Modules\Appraisal\Support\CyclePeople;
use Modules\Appraisal\Support\CycleProgress;
use Modules\Appraisal\Support\CycleResults;

class AppraisalCycleController extends Controller
{
    use ListsRecords;


    public function __construct()
    {
        $this->authorizeResource(AppraisalCycle::class, 'appraisal_cycle');
    }

    /** Khung trang; dòng của bảng do AppraisalCycleApiController trả về. */
    public function index(Request $request)
    {
        $canManageAll = AreaScope::allOrganizations($request->user());
        $own          = AppraisalCycle::query()->when(! $canManageAll, fn ($q) => $q->where('organization_id', (string) $request->user()->organization_id));
        $tabs         = [
            ''          => ['Tất cả đợt', 'Mỗi đợt chấm một nhóm người'],
            'planning'  => [AppraisalCycleStatus::Planning->label(), 'Cần chọn người được chấm và người chấm'],
            'active'    => [AppraisalCycleStatus::Active->label(), 'Còn phiếu chưa nộp hoặc chưa chốt'],
            'completed' => [AppraisalCycleStatus::Completed->label(), 'Mọi phiếu đã chốt, có kết quả để xem'],
        ];
        if ($own->clone()->where('status', AppraisalCycleStatus::Cancelled)->exists()) {
            $tabs['cancelled'] = [AppraisalCycleStatus::Cancelled->label(), 'Không tính vào kết quả'];
        }

        return view('appraisal::cycles.index', [
            'tabs'          => $tabs,
            'years'         => $own->toBase()->selectRaw('DISTINCT YEAR(start_date) as year')->orderByDesc('year')->pluck('year'),
            'organizations' => $canManageAll ? Organization::active()->orderBy('name')->get(['id', 'name']) : collect(),
        ]);
    }

    public function create(Request $request)
    {
        $isGlobalManager = AreaScope::allOrganizations($request->user());
        $organizations   = $isGlobalManager ? Organization::active()->orderBy('name')->get(['id', 'name']) : collect();

        $readiness       = AppraisalReadiness::byOrganization($isGlobalManager ? null : $request->user()->organization_id);

        return view('appraisal::cycles.create', compact('isGlobalManager', 'organizations', 'readiness') + ['organization' => $request->user()->organization]);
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
            ->with('success', 'Đã tạo đợt đánh giá "' . $cycle->name . '". Bước tiếp theo: giao việc chấm.');
    }

    /** Trang của đợt: tiến độ, giao việc chấm, kết quả từng người. */
    public function edit(AppraisalCycle $appraisal_cycle, CompetencyScorer $scorer)
    {
        $appraisal_cycle->load('organization');
        [$everyone, $results] = $this->everyone($appraisal_cycle);

        // Đợt đánh giá lại lấy học viên từ đơn đào tạo, không giao thêm tay được.
        $candidates = $appraisal_cycle->training_order_id === null ? CycleCandidates::subjects($appraisal_cycle) : collect();
        [$q, $group] = [request()->query('q'), request()->query('group')];
        $group      = is_string($group) && isset(CyclePeople::GROUPS[$group]) ? $group : null;
        $found      = is_string($q) && trim($q) !== '' ? $everyone->filter(fn ($person) => CyclePeople::matches($person, $q)) : $everyone;
        $people     = $found->when($group, fn ($rows) => $rows->where('group', $group))->values();
        $page       = max(1, request()->integer('page', 1));
        $frameworks = $candidates->whereNull('blocked')->pluck('frameworkId')->unique();

        return view('appraisal::cycles.edit', [
            'cycle'      => $appraisal_cycle,
            'progress'   => CycleProgress::of([$appraisal_cycle])[$appraisal_cycle->id],
            'scored'     => CycleResults::scoredIn([$appraisal_cycle])->get($appraisal_cycle->id, collect()),
            'people'     => (new LengthAwarePaginator($people->forPage($page, $this->perPage()), $people->count(), $this->perPage(), $page, ['path' => request()->url()]))->withQueryString(),
            'counts'     => $found->countBy('group'),
            'group'      => $group,
            'results'    => $results,
            'resultsUrl' => CycleResults::link($appraisal_cycle, request()->user()),
            'summaryUrl' => Navigation::link('backend.gap-summaries.index', request()->user()),
            'unclear'    => AppraisalCriterionResult::unclearIn($appraisal_cycle),
            'candidates' => $candidates,
            'assessors'  => $appraisal_cycle->training_order_id === null ? CycleCandidates::assessors($appraisal_cycle->organization_id) : collect(),
            // Các vị trí dùng chung một khung thì nói được chắc chắn từng nguồn chiếm bao nhiêu phần.
            'shares'     => $frameworks->count() === 1 ? $scorer->sourceShares($frameworks->first()) : null,
        ]);
    }

    public function update(Request $request, AppraisalCycle $appraisal_cycle, UpdateAppraisalCycleAction $action): RedirectResponse
    {
        try {
            $action->handle($appraisal_cycle, StoreAppraisalCycleData::validateAndCreate($request->only('name', 'start_date', 'end_date')));
        } catch (\DomainException $e) {
            return back()->withInput()->withErrors(['error' => $e->getMessage()]);
        }

        return redirect()->route('backend.appraisal-cycles.edit', $appraisal_cycle)->with('success', 'Đã lưu tên và thời gian của đợt.');
    }

    /** @return array{0: Collection, 1: array<string, object>} người trong đợt theo thứ tự cần xử lý, và kết quả của họ */
    private function everyone(AppraisalCycle $cycle): array
    {
        $cycle->load(['assignments.subject', 'assignments.assessor', 'assignments.roleProfile.jobPosition', 'assignments.form']);
        $results = CycleResults::byPerson($cycle);

        return [CyclePeople::of($cycle, $results, TwinConsent::peopleIn($cycle->organization_id, $cycle->assignments->pluck('subject_person_id'))), $results];
    }

    /** Một người trong đợt: phiếu nào còn việc, các nguồn chấm thế nào, kết luận ra sao. */
    public function subjectDashboard(AppraisalCycle $appraisal_cycle, Person $person, GetSubjectCycleScoreMatrixHandler $handler)
    {
        $this->authorize('view', $appraisal_cycle);

        abort_unless($appraisal_cycle->assignments()->where('subject_person_id', $person->id)->exists(), 404);
        TwinConsent::assertReadable(request()->user(), $person->id, $appraisal_cycle->organization_id);

        // Người kế tiếp theo đúng thứ tự của danh sách, để xử lý lần lượt mà không phải quay lại đợt.
        $everyone = $this->everyone($appraisal_cycle)[0];
        $at       = $everyone->search(fn (object $row) => $row->id === $person->id);
        $data     = $handler->handle(new GetSubjectCycleScoreMatrixQuery($appraisal_cycle, $person));

        $everyone[$at]->tasks->each(function (AppraisalAssignment $task) use ($appraisal_cycle) {
            $task->setRelation('cycle', $appraisal_cycle);
            $task->form?->setRelation('assignment', $task);
        });

        return view('appraisal::cycles.subject-dashboard', [
            'cycle'       => $appraisal_cycle,
            'person'      => $everyone[$at],
            'next'        => $everyone->slice($at + 1)->concat($everyone->take($at))->firstWhere('agreed', true),
            'rows'        => $data['rows'],
            'missing'     => $data['missing'],
            'summaryUrl'  => Navigation::link('backend.gap-summaries.index', request()->user()),
            'resultsUrl'  => CycleResults::link($appraisal_cycle, request()->user()),
        ]);
    }

    public function destroy(AppraisalCycle $appraisal_cycle, DestroyAppraisalCycleAction $action): RedirectResponse
    {
        try {
            $name = $action->handle($appraisal_cycle);
        } catch (\DomainException $e) {
            throw ValidationException::withMessages(['error' => $e->getMessage()])->redirectTo(route('backend.appraisal-cycles.edit', $appraisal_cycle));
        }

        return redirect()->route('backend.appraisal-cycles.index')
            ->with('success', 'Đã xóa đợt đánh giá "' . $name . '".');
    }
}
