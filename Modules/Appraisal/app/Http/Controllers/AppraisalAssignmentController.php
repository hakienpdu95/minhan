<?php

namespace Modules\Appraisal\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Modules\Appraisal\Actions\DestroyAppraisalAssignmentAction;
use Modules\Appraisal\Actions\StoreAppraisalAssignmentAction;
use Modules\Appraisal\Data\StoreAppraisalAssignmentData;
use Modules\Appraisal\Models\AppraisalAssignment;
use Modules\Appraisal\Models\AppraisalCycle;

class AppraisalAssignmentController extends Controller
{
    public function store(Request $request, AppraisalCycle $cycle, StoreAppraisalAssignmentAction $action): RedirectResponse
    {
        $this->authorize('update', $cycle);

        $data = StoreAppraisalAssignmentData::validateAndCreate($request->all());

        try {
            $action->handle($cycle, $data);
        } catch (\DomainException $e) {
            return back()->withInput()->withErrors(['error' => $e->getMessage()]);
        }

        return redirect()->route('backend.appraisal-cycles.edit', $cycle)
            ->with('success', 'Đã tạo phân công đánh giá.');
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
            ->with('success', 'Đã xóa phân công đánh giá.');
    }
}
