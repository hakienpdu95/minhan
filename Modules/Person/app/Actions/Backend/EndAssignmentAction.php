<?php

namespace Modules\Person\Actions\Backend;

use Lorisleiva\Actions\Concerns\AsAction;
use Modules\Person\Enums\AssignmentStatus;
use Modules\Person\Models\Assignment;

/** SRS01-FR-ID-008: kết thúc assignment phải re-evaluate derived permissions. */
class EndAssignmentAction
{
    use AsAction;

    public function handle(Assignment $assignment, ?string $endDate = null): Assignment
    {
        $assignment->update([
            'status'   => AssignmentStatus::Ended->value,
            'end_date' => $endDate ?? now()->toDateString(),
        ]);

        // TODO(RBAC-01/RBAC-02): khi permission catalog resource/action/scope ra đời,
        // gọi lại đây để invalidate permission cache theo person/position — hiện chưa
        // có liên kết Assignment -> permission derive, chỉ ghi placeholder theo đúng
        // yêu cầu FR để không quên khi RBAC group được implement (Phase 1.5).

        return $assignment;
    }
}
