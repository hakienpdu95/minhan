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
use Modules\Evidence\Contracts\FileScannerInterface;
use Modules\Evidence\Enums\EvidenceIntakeStatus;
use Modules\Evidence\Enums\EvidenceScanResult;
use Modules\Evidence\Models\Evidence;
use Modules\Evidence\Models\EvidenceFile;
use Modules\Evidence\Scanning\ScanVerdict;
use Modules\Evidence\Support\AllowedMimeTypes;
use Throwable;

/** Kiểm định dạng rồi quét mã độc một tệp. Chỉ tệp qua cả hai mới rời khu cách ly; quét hỏng thì tệp nằm lại và minh chứng chưa được xử lý tiếp. */
class ScanEvidenceFileJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public function __construct(public EvidenceFile $file) {}

    public function handle(FileScannerInterface $scanner): void
    {
        $disk      = Storage::disk($this->file->storage_disk);
        $path      = $this->file->file_path;
        $mimeType  = $disk->mimeType($path);
        $checksum  = hash_file('sha256', $disk->path($path));
        $mimeValid = AllowedMimeTypes::isAllowed($mimeType);
        // Sai định dạng thì xóa luôn, không cần quét.
        $verdict   = $mimeValid ? $this->scan($scanner, $disk->path($path)) : null;

        if ($verdict?->result->allowsAccess()) {
            $newPath = str_replace('evidence-quarantine/', 'evidence-verified/', $path);
            $newPath === $path || $disk->move($path, $newPath);
            $path = $newPath;
        }

        DB::transaction(function () use ($scanner, $verdict, $mimeType, $checksum, $path) {
            $verdict && $this->file->scans()->create(['scan_provider' => $scanner->name(), 'scan_result' => $verdict->result, 'threat_signature' => $verdict->threat, 'scanned_at' => now()]);
            $this->file->update(['mime_type' => $mimeType, 'checksum' => $checksum, 'file_path' => $path]);
            $this->refreshEvidenceStatus($this->file->evidence);
        });

        if (! $mimeValid || $verdict->result === EvidenceScanResult::Infected) {
            $disk->delete($path);
        }
    }

    private function scan(FileScannerInterface $scanner, string $path): ScanVerdict
    {
        try {
            return $scanner->scan($path);
        } catch (Throwable $e) {
            report($e);

            return new ScanVerdict(EvidenceScanResult::Error);
        }
    }

    private function refreshEvidenceStatus(Evidence $evidence): void
    {
        $files = $evidence->files()->with('latestScan')->get();
        if ($files->contains(fn (EvidenceFile $f) => ! $f->isChecked())) {
            return;
        }
        $result   = fn (EvidenceFile $f) => $f->latestScan?->scan_result;
        $rejected = $files->contains(fn (EvidenceFile $f) => ! AllowedMimeTypes::isAllowed($f->mime_type) || $result($f) === EvidenceScanResult::Infected);

        $evidence->update(['intake_status' => match (true) {
            $rejected                                                 => EvidenceIntakeStatus::RejectedMalware,
            $files->every(fn (EvidenceFile $f) => $f->isValid())      => EvidenceIntakeStatus::FormatChecked,
            default                                                   => EvidenceIntakeStatus::Quarantined,
        }]);
        ActivityLogger::record('evidence', "intake.{$evidence->intake_status->value}", $evidence);
    }
}
