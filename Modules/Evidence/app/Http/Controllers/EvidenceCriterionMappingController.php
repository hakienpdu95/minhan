<?php

namespace Modules\Evidence\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Modules\Evidence\Actions\DestroyEvidenceCriterionMappingAction;
use Modules\Evidence\Actions\StoreEvidenceCriterionMappingAction;
use Modules\Evidence\Actions\UpdateEvidenceCriterionMappingStatusAction;
use Modules\Evidence\Data\StoreEvidenceCriterionMappingData;
use Modules\Evidence\Enums\EvidenceCriterionMappingStatus;
use Modules\Evidence\Models\Evidence;
use Modules\Evidence\Models\EvidenceCriterionMapping;

class EvidenceCriterionMappingController extends Controller
{
    public function store(Request $request, Evidence $evidence, StoreEvidenceCriterionMappingAction $action): RedirectResponse
    {
        $this->authorize('mapToCriteria', $evidence);

        $data = StoreEvidenceCriterionMappingData::validateAndCreate($request->all());

        $action->handle($evidence, $request->user(), $data);

        return redirect()->back()
            ->with('success', 'Đã ánh xạ minh chứng "' . $evidence->title . '" vào tiêu chí.');
    }

    public function confirm(EvidenceCriterionMapping $mapping, UpdateEvidenceCriterionMappingStatusAction $action): RedirectResponse
    {
        $this->authorize('updateStatus', $mapping);

        $action->handle($mapping, EvidenceCriterionMappingStatus::Confirmed);

        return redirect()->back()->with('success', 'Đã xác nhận ánh xạ.');
    }

    public function reject(EvidenceCriterionMapping $mapping, UpdateEvidenceCriterionMappingStatusAction $action): RedirectResponse
    {
        $this->authorize('updateStatus', $mapping);

        $action->handle($mapping, EvidenceCriterionMappingStatus::Rejected);

        return redirect()->back()->with('success', 'Đã bác bỏ ánh xạ.');
    }

    public function destroy(EvidenceCriterionMapping $mapping, DestroyEvidenceCriterionMappingAction $action): RedirectResponse
    {
        $this->authorize('delete', $mapping);

        try {
            $action->handle($mapping);
        } catch (\DomainException $e) {
            throw ValidationException::withMessages(['error' => $e->getMessage()]);
        }

        return redirect()->back()->with('success', 'Đã xóa ánh xạ.');
    }
}
