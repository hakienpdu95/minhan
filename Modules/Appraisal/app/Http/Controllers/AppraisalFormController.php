<?php

namespace Modules\Appraisal\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Person;
use App\Services\AssessmentNotifier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Modules\Appraisal\Actions\CompleteAppraisalFormAction;
use Modules\Appraisal\Actions\StoreAppraisalCriterionResultAction;
use Modules\Appraisal\Actions\SubmitAppraisalFormAction;
use Modules\Appraisal\Actions\VoidAppraisalFormAction;
use Modules\Appraisal\Data\StoreAppraisalCriterionResultData;
use Modules\Appraisal\Enums\AppraisalFormStatus;
use Modules\Appraisal\Enums\AssessmentMethod;
use Modules\Appraisal\Models\AppraisalForm;
use Modules\Appraisal\Queries\ListAssignmentCriteriaHandler;
use Modules\Appraisal\Queries\ListAssignmentCriteriaQuery;
use Modules\Appraisal\Services\CompetencyScorer;
use Modules\Appraisal\Support\FormStanding;
use Modules\Evidence\Models\Evidence;
use Modules\Evidence\Support\EvidenceSubmissionPolicy;
use Modules\Twin\Models\TwinStateNode;

class AppraisalFormController extends Controller
{
    /** Hai lựa chọn không phải cấp độ gửi kèm mã một tiêu chí của năng lực, để biết đang chấm năng lực nào. */
    private const BELOW_FIRST_LEVEL = 'below:';

    private const INSUFFICIENT = 'insufficient:';

    public function index()
    {
        $statuses = collect(AppraisalFormStatus::cases())->map(fn ($s) => ['value' => $s->value, 'text' => $s->label()])->all();
        $methods  = collect(AssessmentMethod::cases())->map(fn ($m) => ['value' => $m->value, 'text' => $m->label()])->all();

        return view('appraisal::forms.index', compact('statuses', 'methods'));
    }

    public function show(AppraisalForm $form, ListAssignmentCriteriaHandler $handler)
    {
        $this->authorize('view', $form);
        // Sau khi rút đồng ý vẫn phải hủy được phiếu, nên không chặn cả trang mà chỉ giấu nội dung.
        if (! request()->user()->person?->owns($form->assignment->subject_person_id) && ! $form->assignment->hasConsent()) {
            return view('appraisal::forms.no-consent', compact('form'));
        }

        $form->load(['assignment.subject', 'assignment.assessor', 'assignment.cycle.organization', 'assignment.form', 'assignment.roleProfile.jobPosition', 'criterionResults.resultEvidences.mapping.evidence', 'criterionResults.proficiencyLevel']);

        $assignment = $form->assignment;
        $user       = request()->user();
        $checklist  = $handler->handle(new ListAssignmentCriteriaQuery($assignment));
        $scope      = $assignment->competencyScope() !== null;

        return view('appraisal::forms.show', [
            'form'        => $form,
            'checklist'   => $checklist,
            'scope'       => $scope,
            // Báo riêng dòng hồ sơ đã gộp có minh chứng nhưng chưa được đồng ý, để người chấm biết vì sao không thấy.
            'blockedRows' => Evidence::rowsMissingConsent($assignment->subject_person_id, $assignment->organizationId()),
            'standing'    => new FormStanding($form, $checklist, $scope, $user->can('score', $form), $user->can('manage', $form)),
            'nodes'       => TwinStateNode::whereIn('person_id', Person::groupOf($assignment->subject_person_id))->where('organization_id', $assignment->organizationId())
                ->whereNotNull('current_snapshot_id')->with('currentSnapshot.proficiencyLevel')->get()->filter(fn (TwinStateNode $node) => $user->can('view', $node))->keyBy('competency_id'),
            'maySubmitEvidence' => $assignment->isSelfAssessment() ? $user->can('create', Evidence::class) : EvidenceSubmissionPolicy::allows($user, $assignment->subject->canonical(), $assignment->organizationId()),
        ]);
    }

    public function storeCriterionResult(Request $request, AppraisalForm $form, StoreAppraisalCriterionResultAction $action, ListAssignmentCriteriaHandler $handler): RedirectResponse
    {
        $this->authorize('score', $form);

        $input  = $request->except('is_below_first_level');
        $choice = is_string($input['criterion_id'] ?? null) ? $input['criterion_id'] : '';
        if (str_starts_with($choice, self::BELOW_FIRST_LEVEL)) {
            $input = ['criterion_id' => substr($choice, strlen(self::BELOW_FIRST_LEVEL)), 'is_below_first_level' => true] + $input;
        } elseif (str_starts_with($choice, self::INSUFFICIENT)) {
            $input = ['criterion_id' => substr($choice, strlen(self::INSUFFICIENT)), 'is_insufficient_data' => true, 'confidence_level' => 1] + $input;
        }
        $data = StoreAppraisalCriterionResultData::validateAndCreate($input);

        try {
            $result = $action->handle($form, $data);
        } catch (\DomainException $e) {
            return back()->withInput()->withErrors(['error' => $e->getMessage()]);
        }

        // Đưa thẳng tới năng lực chưa chấm tiếp theo; chấm hết rồi thì về đầu trang, nơi có nút nộp.
        $scored = $form->criterionResults()->pluck('competency_id');
        $next   = $handler->handle(new ListAssignmentCriteriaQuery($form->assignment))->pluck('role_profile_competency')->first(fn ($need) => ! $scored->contains($need->competency_id));

        return redirect()->to(route('backend.appraisal-forms.show', $form) . ($next ? "#nang-luc-{$next->competency_id}" : ''))
            ->with('success', "Đã lưu kết quả chấm \"{$result->competency->name}\".");
    }

    public function submit(Request $request, AppraisalForm $form, SubmitAppraisalFormAction $action, AssessmentNotifier $notifier): RedirectResponse
    {
        $this->authorize('score', $form);

        try {
            $action->handle($form);
        } catch (\DomainException $e) {
            return back()->withErrors(['error' => $e->getMessage()]);
        }

        $notifier->formSubmitted($form, $request->user());

        return redirect()->route('backend.appraisal-forms.show', $form)
            ->with('success', 'Đã nộp phiếu. Điểm tính vào Bản sao số sau khi quản lý đợt chốt.');
    }

    public function complete(AppraisalForm $form, CompleteAppraisalFormAction $action): RedirectResponse
    {
        $this->authorize('manage', $form);

        try {
            $action->handle($form);
        } catch (\DomainException $e) {
            return back()->withErrors(['error' => $e->getMessage()]);
        }

        return $this->backToSubject($form)
            ->with('success', app(CompetencyScorer::class)->counts($form) ? 'Đã chốt phiếu và cập nhật Bản sao số.' : 'Đã chốt phiếu tự đánh giá. Chờ quản lý hoặc chuyên gia chấm mới ra cấp độ.');
    }

    public function void(AppraisalForm $form, VoidAppraisalFormAction $action): RedirectResponse
    {
        $this->authorize('manage', $form);

        try {
            $action->handle($form);
        } catch (\DomainException $e) {
            return back()->withErrors(['error' => $e->getMessage()]);
        }

        return $this->backToSubject($form)
            ->with('success', 'Đã hủy phiếu đánh giá.');
    }

    /** Quản lý xong một phiếu thì về người đó trong đợt, nơi thấy phiếu còn lại và người tiếp theo. */
    private function backToSubject(AppraisalForm $form): RedirectResponse
    {
        $task = $form->assignment;

        return $task->hasConsent() ? redirect()->route('backend.appraisal-cycles.subjects.show', [$task->cycle_id, $task->subject_person_id]) : redirect()->route('backend.appraisal-cycles.edit', $task->cycle_id);
    }
}
