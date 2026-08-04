<?php

namespace Modules\Export\Actions;

use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\Concerns\AsAction;
use Modules\Export\Enums\ExportRequestStatus;
use Modules\Export\Models\ExportRequest;

class RejectExportRequestAction
{
    use AsAction;

    public function handle(ExportRequest $request, int $approverId, string $reason): ExportRequest
    {
        if ($request->status !== ExportRequestStatus::Requested) {
            throw ValidationException::withMessages(['status' => 'Yêu cầu này không còn ở trạng thái chờ phê duyệt.']);
        }

        if ((int) $request->requested_by === $approverId) {
            throw ValidationException::withMessages(['approver' => 'Không thể tự xử lý yêu cầu export do chính mình tạo (SoD).']);
        }

        $request->update([
            'status'            => ExportRequestStatus::Rejected->value,
            'approved_by'       => $approverId,
            'approved_at'       => now(),
            'rejection_reason'  => $reason,
        ]);

        return $request->refresh();
    }
}
