<?php

namespace Modules\Evidence\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\ActivityLog\Core\ActivityLogger;
use Modules\Evidence\Enums\EvidenceIntakeStatus;
use Modules\Evidence\Enums\EvidenceScanResult;
use Modules\Evidence\Models\EvidenceFile;
use Modules\Evidence\Support\AllowedMimeTypes;

class ScanEvidenceFileJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public function __construct(public EvidenceFile $file) {}

    public function handle(): void
    {
        $disk = Storage::disk($this->file->storage_disk);

        $mimeType  = $disk->mimeType($this->file->file_path);
        $checksum  = hash_file('sha256', $disk->path($this->file->file_path));
        $mimeValid = AllowedMimeTypes::isAllowed($mimeType);

        $newPath = $this->file->file_path;

        if ($mimeValid) {
            $newPath = str_replace('evidence-quarantine/', 'evidence-verified/', $this->file->file_path);
            $disk->move($this->file->file_path, $newPath);
        }

        $this->file->update([
            'mime_type' => $mimeType,
            'checksum'  => $checksum,
            'file_path' => $newPath,
        ]);

        $this->file->scans()->create([
            'scan_provider' => 'none',
            'scan_result'   => EvidenceScanResult::SkippedInPhase0->value,
            'scanned_at'    => now(),
        ]);

        if (! $mimeValid) {
            $disk->delete($this->file->file_path);
        }

        $this->refreshEvidenceStatus();
    }

    private function refreshEvidenceStatus(): void
    {
        $evidence = $this->file->evidence;
        $files    = $evidence->files()->get();

        if ($files->contains(fn (EvidenceFile $f) => $f->mime_type === null)) {
            return;
        }

        $anyInvalid = $files->contains(fn (EvidenceFile $f) => ! AllowedMimeTypes::isAllowed($f->mime_type));

        DB::transaction(function () use ($evidence, $anyInvalid) {
            $evidence->update([
                'intake_status' => $anyInvalid
                    ? EvidenceIntakeStatus::RejectedMalware->value
                    : EvidenceIntakeStatus::FormatChecked->value,
            ]);
            ActivityLogger::record('evidence', "intake.{$evidence->intake_status->value}", $evidence);
        });
    }
}
