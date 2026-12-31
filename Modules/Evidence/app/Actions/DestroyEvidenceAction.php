<?php

namespace Modules\Evidence\Actions;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Lorisleiva\Actions\Concerns\AsAction;
use Modules\ActivityLog\Core\ActivityLogger;
use Modules\Evidence\Models\Evidence;

class DestroyEvidenceAction
{
    use AsAction;

    public function handle(Evidence $evidence): string
    {
        $title = $evidence->title;
        $files = $evidence->files;

        DB::transaction(function () use ($evidence, $files) {
            // Khóa ánh xạ trước khi kiểm tra: phiếu đang chấm không kịp viện dẫn vào giữa lúc xóa.
            $evidence->criterionMappings()->lockForUpdate()->get();
            if ($evidence->criterionMappings()->whereHas('citations')->exists()) {
                throw new \DomainException('Minh chứng đã được viện dẫn trong phiếu đánh giá nên không xóa được. Nếu không muốn dùng nữa, hãy thu hồi và ghi lý do.');
            }
            $evidence->delete();
            ActivityLogger::record('evidence', 'deleted', $evidence, ['files' => $files->count()]);
        });

        // Xóa file sau cùng: giao dịch bị hoàn tác thì file vẫn còn.
        foreach ($files as $file) {
            Storage::disk($file->storage_disk)->delete($file->file_path);
        }

        return $title;
    }
}
