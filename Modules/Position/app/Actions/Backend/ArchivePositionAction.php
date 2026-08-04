<?php

namespace Modules\Position\Actions\Backend;

use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\Concerns\AsAction;
use Modules\Position\Enums\PositionStatus;
use Modules\Position\Models\Position;

/**
 * SRS01-FR-STR-003/007 (GAP_ANALYSIS_v1.0.md §3.3 STR-04): "impact preview" trước
 * khi archive — chặn nếu còn subordinate position đang active (SRS01-BR-007:
 * "Không archive org unit còn child/active position nếu chưa xử lý dependency").
 */
class ArchivePositionAction
{
    use AsAction;

    /** @return array{blocked:bool, active_subordinates:int} */
    public function previewImpact(Position $position): array
    {
        $activeSubordinates = $position->subordinatePositions()
            ->where('status', PositionStatus::Active->value)
            ->count();

        return [
            'blocked'             => $activeSubordinates > 0,
            'active_subordinates' => $activeSubordinates,
        ];
    }

    public function handle(Position $position): Position
    {
        $impact = $this->previewImpact($position);

        if ($impact['blocked']) {
            throw ValidationException::withMessages([
                'status' => "Không thể lưu trữ — còn {$impact['active_subordinates']} vị trí báo cáo trực tiếp đang active. Chuyển quản lý cho các vị trí đó trước.",
            ]);
        }

        $position->update(['status' => PositionStatus::Archived->value, 'updated_by' => auth()->id()]);

        return $position;
    }
}
