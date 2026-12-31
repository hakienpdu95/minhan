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
