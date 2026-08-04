<?php

namespace Modules\Export\Actions;

use Illuminate\Support\Facades\Storage;
use Lorisleiva\Actions\Concerns\AsAction;
use Modules\Export\Enums\ExportRequestStatus;
use Modules\Export\Models\ExportRequest;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Link tải là signed+expiring ở tầng route (middleware 'signed', xem
 * ExportRequestController::download) — đây là lớp kiểm tra thứ 2 ở tầng
 * business rule: dù URL còn chữ ký hợp lệ, nếu quá expires_at hoặc file đã bị
 * dọn thì vẫn từ chối và đánh dấu Expired.
 */
class DownloadExportFileAction
{
    use AsAction;

    public function handle(ExportRequest $request): StreamedResponse
    {
        if (! in_array($request->status, [ExportRequestStatus::Ready, ExportRequestStatus::Downloaded], true)) {
            abort(403, 'File chưa sẵn sàng hoặc đã bị từ chối/lỗi.');
        }

        if ($request->isExpired()) {
            $request->update(['status' => ExportRequestStatus::Expired->value]);
            abort(410, 'Link tải đã hết hạn — vui lòng tạo yêu cầu export mới.');
        }

        if (! $request->file_path || ! Storage::disk($request->file_disk)->exists($request->file_path)) {
            abort(404, 'File export không tồn tại (có thể đã bị dọn dẹp).');
        }

        $request->update([
            'status'         => ExportRequestStatus::Downloaded->value,
            'downloaded_at'  => $request->downloaded_at ?? now(),
            'download_count' => $request->download_count + 1,
        ]);

        $filename = 'export_' . $request->uuid . '.xlsx';

        return Storage::disk($request->file_disk)->download($request->file_path, $filename);
    }
}
