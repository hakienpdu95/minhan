<?php

namespace Modules\Export\Actions;

use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\Concerns\AsAction;
use Modules\Export\Enums\ExportRequestStatus;
use Modules\Export\Models\ExportRequest;

/**
 * SRS01-FR-OPS-002 — SoD: người phê duyệt export nhạy cảm PHẢI khác người
 * yêu cầu (cùng nguyên tắc self-approval-block đã dùng ở RoleScope::
 * ApproveRoleScopeGrantAction cho RBAC-04). Duyệt xong sinh file ngay
 * (GenerateExportFileAction) — MVP đồng bộ, chưa cần queue vì export
 * Deployment target/project không lớn tới mức phải xử lý bất đồng bộ.
 */
class ApproveExportRequestAction
{
    use AsAction;

    public function handle(ExportRequest $request, int $approverId): ExportRequest
    {
        if ($request->status !== ExportRequestStatus::Requested) {
            throw ValidationException::withMessages(['status' => 'Yêu cầu này không còn ở trạng thái chờ phê duyệt.']);
        }

        if ((int) $request->requested_by === $approverId) {
            throw ValidationException::withMessages(['approver' => 'Không thể tự phê duyệt yêu cầu export do chính mình tạo (SoD).']);
        }

        $request->update([
            'status'      => ExportRequestStatus::Approved->value,
            'approved_by' => $approverId,
            'approved_at' => now(),
        ]);

        return app(GenerateExportFileAction::class)->handle($request->refresh());
    }
}
