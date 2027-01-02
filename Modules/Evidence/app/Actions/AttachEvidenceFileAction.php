<?php

namespace Modules\Evidence\Actions;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Lorisleiva\Actions\Concerns\AsAction;
use Modules\Evidence\Jobs\ScanEvidenceFileJob;
use Modules\Evidence\Models\Evidence;
use Modules\Evidence\Models\EvidenceFile;
use Modules\Evidence\Support\AllowedMimeTypes;

class AttachEvidenceFileAction
{
    use AsAction;

    public function handle(Evidence $evidence, UploadedFile $upload): EvidenceFile
    {
        $evidence->assertConsent();
        // Tên lưu là UUID, nằm ngoài thư mục public; tên gốc chỉ giữ trong CSDL để hiện và đặt lại khi tải xuống.
        $path = $upload->storeAs("evidence-quarantine/{$evidence->id}", Str::uuid() . '.' . AllowedMimeTypes::storedExtension($upload->getClientOriginalName()), 'local');

        $file = EvidenceFile::create([
            'evidence_id'        => $evidence->id,
            'original_file_name' => $upload->getClientOriginalName(),
            'storage_disk'       => 'local',
            'file_path'          => $path,
            'file_size_bytes'    => $upload->getSize(),
        ]);

        ScanEvidenceFileJob::dispatch($file);

        return $file;
    }
}
