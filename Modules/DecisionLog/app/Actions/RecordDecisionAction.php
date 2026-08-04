<?php

namespace Modules\DecisionLog\Actions;

use Lorisleiva\Actions\Concerns\AsAction;
use Modules\DecisionLog\Data\Requests\RecordDecisionData;
use Modules\DecisionLog\Enums\OpenDecisionStatus;
use Modules\DecisionLog\Models\DecisionLogEntry;
use Modules\DecisionLog\Models\OpenDecision;

/**
 * "Chốt" một OPEN-*: ghi 1 decision_log_entries mới (append-only, không sửa/xóa
 * entry cũ) rồi chuyển OpenDecision.status -> decided. Nếu OpenDecision đã
 * decided trước đó và cần quyết định lại (supersede), entry mới vẫn được thêm
 * vào — lịch sử được giữ nguyên, đúng nguyên tắc audit_events append-only
 * (GAP_ANALYSIS_v1.0.md §3.2 nhóm OPS-03, §8 cơ chế cập nhật tài liệu).
 */
class RecordDecisionAction
{
    use AsAction;

    public function handle(OpenDecision $decision, RecordDecisionData $data): DecisionLogEntry
    {
        $entry = DecisionLogEntry::create([
            'organization_id'  => $decision->organization_id,
            'open_decision_id' => $decision->id,
            'chosen_option'    => $data->chosen_option,
            'rationale'        => $data->rationale,
            'decided_by'       => auth()->id(),
            'decided_at'       => now(),
        ]);

        $decision->update(['status' => OpenDecisionStatus::Decided->value]);

        return $entry;
    }
}
