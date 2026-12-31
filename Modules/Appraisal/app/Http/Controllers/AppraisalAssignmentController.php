<?php

namespace Modules\Appraisal\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Modules\ActivityLog\Core\ActivityLogger;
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

    public function destroy(AppraisalCycle $cycle, AppraisalAssignment $assignment): RedirectResponse
    {
        $this->authorize('update', $cycle);

        abort_unless($assignment->cycle_id === $cycle->id, 404);

        DB::transaction(function () use ($assignment) {
            $assignment->delete();
            ActivityLogger::record('appraisal', 'assignment.deleted', $assignment, $assignment->only(['cycle_id', 'subject_person_id', 'assessor_person_id', 'role_profile_id']));
        });

        return redirect()->route('backend.appraisal-cycles.edit', $cycle)
            ->with('success', 'Đã xóa phân công đánh giá.');
    }
}
