<?php

namespace Modules\Evidence\Actions;

use Illuminate\Support\Facades\Storage;
use Lorisleiva\Actions\Concerns\AsAction;
use Modules\Evidence\Models\Evidence;

class DestroyEvidenceAction
{
    use AsAction;

    public function handle(Evidence $evidence): string
    {
        $title = $evidence->title;

        foreach ($evidence->files as $file) {
            Storage::disk($file->storage_disk)->delete($file->file_path);
        }

        $evidence->delete();

        return $title;
    }
}
