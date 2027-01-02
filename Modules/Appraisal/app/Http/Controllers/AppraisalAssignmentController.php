<?php

namespace Modules\Appraisal\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Services\AssessmentNotifier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Modules\Appraisal\Actions\AssignAssessorsAction;
use Modules\Appraisal\Actions\DestroyAppraisalAssignmentAction;
use Modules\Appraisal\Data\AssignAssessorsData;
use Modules\Appraisal\Models\AppraisalAssignment;
use Modules\Appraisal\Models\AppraisalCycle;

class AppraisalAssignmentController extends Controller
{
    public function store(Request $request, AppraisalCycle $cycle, AssignAssessorsAction $action, AssessmentNotifier $notifier): RedirectResponse
    {
        $this->authorize('update', $cycle);

        $data  = AssignAssessorsData::validateAndCreate($request->all());
        $known = $cycle->assignments()->pluck('id');

        try {
            ['created' => $created, 'skipped' => $skipped] = $action->handle($cycle, $data);
        } catch (\DomainException $e) {
            return back()->withInput()->withErrors(['error' => $e->getMessage()]);
        }

        $notifier->formsAssigned($cycle->assignments()->whereKeyNot($known->all())->get(), $request->user());

        return redirect()->route('backend.appraisal-cycles.edit', $cycle)
            ->with('success', $created === 0 ? 'Những người này đã được giao từ trước, không tạo phiếu mới.' : "Đã giao {$created} phiếu chấm." . ($skipped ? " Bỏ qua {$skipped} phiếu đã giao trước đó." : ''));
    }

    public function destroy(AppraisalCycle $cycle, AppraisalAssignment $assignment, DestroyAppraisalAssignmentAction $action): RedirectResponse
    {
        $this->authorize('update', $cycle);

        abort_unless($assignment->cycle_id === $cycle->id, 404);

        try {
            $action->handle($assignment);
        } catch (\DomainException $e) {
            return back()->withErrors(['error' => $e->getMessage()]);
        }

        return redirect()->route('backend.appraisal-cycles.edit', $cycle)
            ->with('success', 'Đã gỡ phiếu khỏi đợt.');
    }
}
