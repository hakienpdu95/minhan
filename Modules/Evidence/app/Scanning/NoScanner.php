<?php

namespace Modules\Evidence\Scanning;

use Modules\Evidence\Contracts\FileScannerInterface;
use Modules\Evidence\Enums\EvidenceScanResult;

/** Chưa có máy quét: ghi đúng là chưa quét, để giao diện không nói quá. */
class NoScanner implements FileScannerInterface
{
    public function name(): string
    {
        return 'none';
    }

    public function scan(string $absolutePath): ScanVerdict
    {
        return new ScanVerdict(EvidenceScanResult::SkippedInPhase0);
    }
}
