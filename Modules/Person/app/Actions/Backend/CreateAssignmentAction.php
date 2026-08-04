<?php

namespace Modules\Person\Actions\Backend;

use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\Concerns\AsAction;
use Modules\Person\Data\Requests\CreateAssignmentData;
use Modules\Person\Enums\AssignmentStatus;
use Modules\Person\Models\Assignment;

/**
 * SRS01-FR-ID-007 (GAP_ANALYSIS_v1.0.md §3.3 ID-04): chống overlap 2 primary
 * assignment cùng thời điểm. OPEN-IAM-05 chưa chốt — mặc định dùng phương án (a)
 * "luôn 1 primary" (an toàn hơn) cho tới khi có quyết định khác trong Decision Log.
 * SRS01-BR-021: assignment retroactive (start_date quá khứ) phải ghi reason.
 */
class CreateAssignmentAction
{
    use AsAction;

    public function handle(CreateAssignmentData $data): Assignment
    {
        if ($data->is_primary && $this->hasOverlappingPrimary($data)) {
            throw ValidationException::withMessages([
                'is_primary' => 'Person này đã có 1 primary assignment khác trong khoảng thời gian này. Kết thúc assignment cũ trước hoặc bỏ chọn primary.',
            ]);
        }

        $startDate = \Carbon\Carbon::parse($data->start_date)->startOfDay();
        $today     = \Carbon\Carbon::today();

        if ($startDate->lt($today) && !$data->retroactive_reason) {
            throw ValidationException::withMessages([
                'retroactive_reason' => 'Assignment có start_date trong quá khứ phải ghi lý do (SRS01-BR-021).',
            ]);
        }

        return Assignment::create([
            'person_id'           => $data->person_id,
            'position_id'         => $data->position_id,
            'type'                => $data->type->value,
            'fte'                 => $data->fte,
            'is_primary'          => $data->is_primary,
            'start_date'          => $data->start_date,
            'end_date'            => $data->end_date,
            'status'              => $startDate->gt($today)
                ? AssignmentStatus::Scheduled->value
                : AssignmentStatus::Active->value,
            'retroactive_reason'  => $data->retroactive_reason,
            'created_by'          => auth()->id(),
        ]);
    }

    private function hasOverlappingPrimary(CreateAssignmentData $data): bool
    {
        return Assignment::where('person_id', $data->person_id)
            ->where('is_primary', true)
            ->whereIn('status', [AssignmentStatus::Active->value, AssignmentStatus::Scheduled->value])
            ->where(function ($q) use ($data) {
                $q->whereNull('end_date')->orWhere('end_date', '>=', $data->start_date);
            })
            ->when($data->end_date, fn ($q) => $q->where('start_date', '<=', $data->end_date))
            ->exists();
    }
}
