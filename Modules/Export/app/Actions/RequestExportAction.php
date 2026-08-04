<?php

namespace Modules\Export\Actions;

use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\Concerns\AsAction;
use Modules\Export\Enums\ExportRequestStatus;
use Modules\Export\Enums\ExportScopeType;
use Modules\Export\Models\ExportRequest;

/**
 * SRS01-FR-OPS-002: bước đầu luồng export nhạy cảm — chỉ ghi lại yêu cầu +
 * field đã chọn, KHÔNG tạo file ngay. File chỉ được sinh sau khi được phê
 * duyệt (ApproveExportRequestAction), tránh phát sinh dữ liệu nhạy cảm ra đĩa
 * trước khi có quyết định duyệt.
 */
class RequestExportAction
{
    use AsAction;

    public function handle(
        int $organizationId,
        ExportScopeType $scopeType,
        int $scopeId,
        string $scopeLabel,
        array $selectedSources,
        array $labelMap,
        int $requestedBy,
        ?string $reason = null,
    ): ExportRequest {
        if (empty($selectedSources)) {
            throw ValidationException::withMessages(['fields' => 'Chọn ít nhất 1 cột để xuất.']);
        }

        return ExportRequest::create([
            'organization_id'  => $organizationId,
            'scope_type'       => $scopeType->value,
            'scope_id'         => $scopeId,
            'scope_label'      => $scopeLabel,
            'selected_sources' => $selectedSources,
            'label_map'        => $labelMap,
            'reason'           => $reason,
            'status'           => ExportRequestStatus::Requested->value,
            'requested_by'     => $requestedBy,
        ]);
    }
}
