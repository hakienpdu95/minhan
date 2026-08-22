<?php

namespace Modules\Assessment\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class HighDivergenceDetected
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public readonly string $responseId,
        public readonly float $divergenceScore,
        public readonly ?string $subjectUserId = null,
    ) {}
}
