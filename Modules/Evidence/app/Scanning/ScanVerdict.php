<?php

namespace Modules\Evidence\Scanning;

use Modules\Evidence\Enums\EvidenceScanResult;

final class ScanVerdict
{
    public function __construct(public readonly EvidenceScanResult $result, public readonly ?string $threat = null) {}
}
