<?php

namespace Modules\Appraisal\Http\Controllers;

use App\Http\Controllers\Controller;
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
use Modules\Evidence\Models\Evidence;

class AppraisalFormController extends Controller
{
    private const BELOW_FIRST_LEVEL = 'below:';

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

        $form->load(['assignment.subject', 'assignment.cycle', 'assignment.form', 'assignment.roleProfile.jobPosition', 'criterionResults.resultEvidences', 'criterionResults.proficiencyLevel']);

        $checklist = $handler->handle(new ListAssignmentCriteriaQuery($form->assignment));

        // Báo riêng dòng hồ sơ đã gộp có minh chứng nhưng chưa được đồng ý, để người chấm biết vì sao không thấy.
        $blockedRows = Evidence::rowsMissingConsent($form->assignment->subject_person_id, $form->assignment->organizationId());

        return view('appraisal::forms.show', compact('form', 'checklist', 'blockedRows'));
    }

    public function storeCriterionResult(Request $request, AppraisalForm $form, StoreAppraisalCriterionResultAction $action): RedirectResponse
    {
        $this->authorize('score', $form);

        // Ô "Chưa đạt L1" gửi kèm mã một tiêu chí của năng lực đó, để biết đang chấm năng lực nào.
        $input = $request->except('is_below_first_level');
        if (is_string($input['criterion_id'] ?? null) && str_starts_with($input['criterion_id'], self::BELOW_FIRST_LEVEL)) {
            $input = ['criterion_id' => substr($input['criterion_id'], strlen(self::BELOW_FIRST_LEVEL)), 'is_below_first_level' => true] + $input;
        }
        $data = StoreAppraisalCriterionResultData::validateAndCreate($input);

        try {
            $action->handle($form, $data);
        } catch (\DomainException $e) {
            return back()->withInput()->withErrors(['error' => $e->getMessage()]);
        }

        return redirect()->route('backend.appraisal-forms.show', $form)
            ->with('success', 'Đã lưu điểm tiêu chí.');
    }

    public function submit(AppraisalForm $form, SubmitAppraisalFormAction $action): RedirectResponse
    {
        $this->authorize('score', $form);

        try {
            $action->handle($form);
        } catch (\DomainException $e) {
            return back()->withErrors(['error' => $e->getMessage()]);
        }

        return redirect()->route('backend.appraisal-forms.show', $form)
            ->with('success', 'Đã nộp phiếu đánh giá.');
    }

    public function complete(AppraisalForm $form, CompleteAppraisalFormAction $action): RedirectResponse
    {
        $this->authorize('view', $form);
        if (! request()->user()->can('appraisal.manage') && ! request()->user()->can('appraisal.manage_own')) {
            abort(403);
        }

        try {
            $action->handle($form);
        } catch (\DomainException $e) {
            return back()->withErrors(['error' => $e->getMessage()]);
        }

        return redirect()->route('backend.appraisal-forms.show', $form)
            ->with('success', app(CompetencyScorer::class)->counts($form) ? 'Đã chốt phiếu đánh giá.' : 'Đã chốt phiếu tự đánh giá. Chờ quản lý hoặc chuyên gia chấm mới ra cấp độ.');
    }

    public function void(AppraisalForm $form, VoidAppraisalFormAction $action): RedirectResponse
    {
        $this->authorize('view', $form);
        if (! request()->user()->can('appraisal.manage') && ! request()->user()->can('appraisal.manage_own')) {
            abort(403);
        }

        try {
            $action->handle($form);
        } catch (\DomainException $e) {
            return back()->withErrors(['error' => $e->getMessage()]);
        }

        return redirect()->route('backend.appraisal-forms.show', $form)
            ->with('success', 'Đã hủy phiếu đánh giá.');
    }
}
