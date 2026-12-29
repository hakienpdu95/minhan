<?php

namespace Modules\GapAnalysis\Http\Controllers;

use App\Enums\PermissionEnum as P;
use App\Enums\RoleEnum;
use App\Http\Controllers\Backend\Concerns\HandlesExchanges;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\AreaScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Modules\Evidence\Enums\EvidenceCategory;
use Modules\GapAnalysis\Enums\DevelopmentActivityStatus;
use Modules\GapAnalysis\Enums\DevelopmentActivityType;
use Modules\GapAnalysis\Enums\DevelopmentPlanStatus;
use Modules\GapAnalysis\Models\DevelopmentActivity;
use Modules\GapAnalysis\Models\DevelopmentPlan;
use Modules\GapAnalysis\Models\DevelopmentPlanGoal;
use Modules\GapAnalysis\Models\GapAnalysis;
use Modules\GapAnalysis\Services\DevelopmentPlanWriter;
use Modules\Twin\Models\TwinStateNode;

class DevelopmentPlanController extends Controller
{
    use HandlesExchanges;

    public function __construct(private readonly DevelopmentPlanWriter $writer) {}

    public function index(Request $request): View
    {
        $this->authorize('viewAny', DevelopmentPlan::class);
        $status = DevelopmentPlanStatus::tryFrom((string) $request->query('status'));

        return view('gapanalysis::plans.index', [
            'status' => $status,
            'plans'  => $this->visible($request->user())->when($status, fn ($q) => $q->where('status', $status))
                ->with(['person', 'gapAnalysis.roleProfile.jobPosition', 'goals.activities'])->latest()->paginate(20)->withQueryString(),
        ]);
    }

    public function store(Request $request, GapAnalysis $gap_analysis): RedirectResponse
    {
        abort_unless($request->user()->can(P::GAP_DEV_MANAGE->value), 403);
        $this->authorize('view', $gap_analysis);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:200'], 'start_date' => ['required', 'date_format:Y-m-d'], 'target_date' => ['required', 'date_format:Y-m-d'],
        ], ['name.*' => 'Nhập tên kế hoạch, tối đa 200 ký tự.', '*.*' => 'Nhập ngày bắt đầu và ngày kết thúc.']);

        $plan = null;
        $back = $this->attempt(function () use (&$plan, $gap_analysis, $data, $request) {
            $plan = $this->writer->open($gap_analysis, $data['name'], $data['start_date'], $data['target_date'], $request->user());
        }, 'Đã lập kế hoạch ở dạng nháp. Hãy thêm hoạt động cho từng mục tiêu.');

        return $plan ? redirect()->route('backend.development-plans.show', $plan)->with('success', session('success')) : $back;
    }

    public function show(Request $request, DevelopmentPlan $development_plan): View
    {
        $this->authorize('view', $development_plan);
        $development_plan->load(['person', 'creator', 'approver', 'gapAnalysis.roleProfile.jobPosition.jobCategory', 'gapAnalysis.items.roleProfileCompetency.competency',
            'goals.roleProfileCompetency.competency', 'goals.activities.provider']);
        $may = $request->user()->can('update', $development_plan);

        return view('gapanalysis::plans.show', [
            'plan'    => $development_plan,
            'may'     => $may,
            'approve' => $may && $request->user()->can('approve', $development_plan),
            'courses' => $may && $development_plan->status === DevelopmentPlanStatus::Draft ? $this->writer->courses($development_plan, $this->organizationId()) : [],
            'nodes'   => TwinStateNode::where('person_id', $development_plan->person_id)->with('currentSnapshot.proficiencyLevel')->get()->keyBy('competency_id'),
        ]);
    }

    public function retarget(Request $request, DevelopmentPlanGoal $goal): RedirectResponse
    {
        $this->authorize('update', $goal->plan);
        $level = (int) $request->validate(['target_level' => ['required', 'integer', 'between:1,5']], ['target_level.*' => 'Chọn mức từ L1 đến L5.'])['target_level'];

        return $this->attempt(fn () => $this->writer->retarget($goal, $level, $request->user()), 'Đã đổi mức mục tiêu.');
    }

    public function removeGoal(Request $request, DevelopmentPlanGoal $goal): RedirectResponse
    {
        $this->authorize('update', $goal->plan);

        return $this->attempt(fn () => $this->writer->removeGoal($goal, $request->user()), 'Đã bỏ mục tiêu.');
    }

    public function addActivity(Request $request, DevelopmentPlanGoal $goal): RedirectResponse
    {
        $this->authorize('update', $goal->plan);
        $data = $request->validate([
            'type'              => ['required', Rule::enum(DevelopmentActivityType::class)],
            'name'              => ['nullable', 'string', 'max:300'],
            'course'            => ['nullable', 'string', 'max:60'],
            'expected_result'   => ['required', 'string', 'max:500'],
            'expected_evidence' => ['required', Rule::enum(EvidenceCategory::class)],
            'start_date'        => ['required', 'date_format:Y-m-d'],
            'due_date'          => ['required', 'date_format:Y-m-d'],
        ], ['type.*' => 'Chọn loại hoạt động.', 'name.*' => 'Tên hoạt động tối đa 300 ký tự.', 'expected_result.*' => 'Nhập kết quả cần đạt, tối đa 500 ký tự.',
            'expected_evidence.*' => 'Chọn loại minh chứng cần nộp.', '*_date.*' => 'Nhập ngày bắt đầu và hạn xong của hoạt động.', 'course.*' => 'Khóa học không hợp lệ.']);

        return $this->attempt(fn () => $this->writer->addActivity($goal, $data, $this->organizationId(), $request->user()), 'Đã thêm hoạt động.');
    }

    public function removeActivity(Request $request, DevelopmentActivity $activity): RedirectResponse
    {
        $this->authorize('update', $activity->goal->plan);

        return $this->attempt(fn () => $this->writer->removeActivity($activity, $request->user()), 'Đã xóa hoạt động.');
    }

    public function move(Request $request, DevelopmentActivity $activity): RedirectResponse
    {
        $this->authorize('update', $activity->goal->plan);
        $to = DevelopmentActivityStatus::from($request->validate(['status' => ['required', Rule::enum(DevelopmentActivityStatus::class)]])['status']);

        return $this->attempt(fn () => $this->writer->move($activity, $to, $request->user()), 'Đã cập nhật tiến độ.');
    }

    public function approve(Request $request, DevelopmentPlan $development_plan): RedirectResponse
    {
        $this->authorize('approve', $development_plan);

        return $this->attempt(fn () => $this->writer->approve($development_plan, $request->user()), 'Đã duyệt kế hoạch.');
    }

    public function reopen(Request $request, DevelopmentPlan $development_plan): RedirectResponse
    {
        $this->authorize('update', $development_plan);

        return $this->attempt(fn () => $this->writer->reopen($development_plan, $request->user()), 'Đã đưa về nháp. Sửa xong phải duyệt lại.');
    }

    public function complete(Request $request, DevelopmentPlan $development_plan): RedirectResponse
    {
        $this->authorize('update', $development_plan);

        return $this->attempt(fn () => $this->writer->complete($development_plan, $request->user()), 'Đã kết thúc kế hoạch.');
    }

    public function cancel(Request $request, DevelopmentPlan $development_plan): RedirectResponse
    {
        $this->authorize('update', $development_plan);
        $note = $this->note(required: true);

        return $this->attempt(fn () => $this->writer->cancel($development_plan, $note, $request->user()), 'Đã hủy kế hoạch.');
    }

    /** Cùng phạm vi với GapAnalysisPolicy::view. */
    private function visible(User $user): Builder
    {
        $query = DevelopmentPlan::query();
        if (AreaScope::allOrganizations($user) || ($user->hasRole(RoleEnum::BusinessAdmin->value) && $user->can(P::GAP_DEV_MANAGE->value))) {
            return $query;
        }
        if ($user->can(P::GAP_DEV_MANAGE->value)) {
            return $query->whereHas('person.memberships', fn ($q) => $q->where('organization_id', $user->current_organization_id)->activeNow());
        }

        return $query->where('person_id', $user->person?->id);
    }
}
