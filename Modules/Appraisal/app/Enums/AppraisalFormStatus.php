<?php

namespace Modules\Appraisal\Enums;

enum AppraisalFormStatus: string
{
    case Draft     = 'draft';
    case Submitted = 'submitted';
    case Completed = 'completed';
    case Voided    = 'voided';

    public function label(): string
    {
        return match ($this) {
            self::Draft     => 'Bản nháp',
            self::Submitted => 'Đã nộp',
            self::Completed => 'Đã chốt',
            self::Voided    => 'Đã hủy',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Draft     => 'badge-ghost',
            self::Submitted => 'badge-info',
            self::Completed => 'badge-success',
            self::Voided    => 'badge-error',
        };
    }

    public function isEditable(): bool
    {
        return $this === self::Draft;
    }
}
