<?php

namespace Modules\Person\Actions\Backend;

use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\Concerns\AsAction;
use Modules\Person\Enums\AssignmentStatus;
use Modules\Person\Enums\PersonStatus;
use Modules\Person\Models\Person;

/**
 * SRS01-FR-ORG-004, §13.2 Privacy controls (GAP_ANALYSIS_v1.0.md §3.3 ID-07):
 * archive/anonymize khi hết mục đích sử dụng, KHÔNG hard-delete (giữ liên kết
 * audit — SRS01-FR-ID-012). Chặn nếu còn assignment active (phải kết thúc trước).
 *
 * OPEN-05/OPEN-IAM-08 (retention policy chi tiết theo entity, legal hold process)
 * CHƯA CHỐT — nên đây chỉ là archive thủ công có kiểm soát, KHÔNG có auto-purge
 * theo retention_policy_id (chưa có policy engine thật, retention_policy_id hiện
 * chỉ là string reference trên Organization — xem ORG-01).
 */
class ArchivePersonAction
{
    use AsAction;

    public function handle(Person $person): Person
    {
        $activeAssignments = $person->assignments()
            ->where('status', AssignmentStatus::Active->value)
            ->count();

        if ($activeAssignments > 0) {
            throw ValidationException::withMessages([
                'status' => "Không thể lưu trữ — còn {$activeAssignments} assignment đang active. Kết thúc assignment trước.",
            ]);
        }

        $person->update(['status' => PersonStatus::Archived->value]);
        $person->delete(); // soft delete — giữ lịch sử, loại khỏi active selector (SRS01-FR-ID-012)

        return $person;
    }
}
