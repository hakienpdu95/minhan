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

class AppraisalFormController extends Controller
{
    public function index()
    {
        $statuses = collect(AppraisalFormStatus::cases())->map(fn ($s) => ['value' => $s->value, 'text' => $s->label()])->all();
        $methods  = collect(AssessmentMethod::cases())->map(fn ($m) => ['value' => $m->value, 'text' => $m->label()])->all();

        return view('appraisal::forms.index', compact('statuses', 'methods'));
    }

    public function show(AppraisalForm $form, ListAssignmentCriteriaHandler $handler)
    {
        $this->authorize('view', $form);

        $form->load(['assignment.subject', 'assignment.cycle', 'assignment.roleProfile', 'criterionResults.resultEvidences', 'criterionResults.proficiencyLevel']);

        $checklist = $handler->handle(new ListAssignmentCriteriaQuery($form->assignment));

        return view('appraisal::forms.show', compact('form', 'checklist'));
    }

    public function storeCriterionResult(Request $request, AppraisalForm $form, StoreAppraisalCriterionResultAction $action): RedirectResponse
    {
        $this->authorize('score', $form);

        $data = StoreAppraisalCriterionResultData::validateAndCreate($request->all());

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
            ->with('success', 'Đã chốt phiếu đánh giá.');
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
