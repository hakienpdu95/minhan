<?php

namespace Modules\Evidence\Enums;

enum EvidenceVerificationMethod: string
{
    case ManualReview = 'manual_review';
    case SystemAuto = 'system_auto';
    case AiAssisted = 'ai_assisted';

    public function label(): string
    {
        return match ($this) {
            self::ManualReview => 'Người duyệt thủ công',
            self::SystemAuto => 'Hệ thống tự duyệt',
            self::AiAssisted => 'AI hỗ trợ gợi ý',
        };
    }
}
