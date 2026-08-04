<?php

namespace Modules\DecisionLog\Actions;

use Lorisleiva\Actions\Concerns\AsAction;
use Modules\DecisionLog\Enums\OpenDecisionStatus;
use Modules\DecisionLog\Models\OpenDecision;

/**
 * Nạp 1 mục vào Open Decision Register (idempotent theo `code` — dùng bởi
 * OpenDecisionRegisterSeeder để seed 34 mục từ GAP_ANALYSIS_v1.0.md §2.2;
 * cũng dùng được khi thêm OPEN mới thủ công qua tương lai nếu cần).
 *
 * @param array{code:string,register_source:string,question:string,options?:array,
 *   owner_label?:string,deadline_label?:string,priority_band:string,
 *   blocked_work_items?:string,source_doc_ref?:string} $attributes
 */
class CreateOpenDecisionAction
{
    use AsAction;

    public function handle(int $organizationId, array $attributes): OpenDecision
    {
        return OpenDecision::withoutTenant()->updateOrCreate(
            [
                'organization_id' => $organizationId,
                'code'            => $attributes['code'],
            ],
            [
                'register_source'    => $attributes['register_source'],
                'question'           => $attributes['question'],
                'options'            => $attributes['options'] ?? null,
                'owner_label'        => $attributes['owner_label'] ?? null,
                'deadline_label'     => $attributes['deadline_label'] ?? null,
                'priority_band'      => $attributes['priority_band'],
                'blocked_work_items' => $attributes['blocked_work_items'] ?? null,
                'source_doc_ref'     => $attributes['source_doc_ref'] ?? null,
                'status'             => $attributes['status'] ?? OpenDecisionStatus::Open->value,
                'created_by'         => auth()->id(),
            ],
        );
    }
}
