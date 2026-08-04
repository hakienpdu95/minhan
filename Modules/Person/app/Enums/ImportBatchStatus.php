<?php

namespace Modules\Person\Enums;

enum ImportBatchStatus: string
{
    case Uploaded   = 'uploaded';
    case Validated  = 'validated';
    case Committing = 'committing';
    case Completed  = 'completed';
    case Partial    = 'partial';
    case Failed     = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::Uploaded   => 'Đã tải lên',
            self::Validated  => 'Đã validate — chờ commit',
            self::Committing => 'Đang commit',
            self::Completed  => 'Hoàn tất',
            self::Partial     => 'Hoàn tất một phần',
            self::Failed      => 'Thất bại',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Uploaded   => 'badge-ghost',
            self::Validated  => 'badge-info',
            self::Committing => 'badge-warning',
            self::Completed  => 'badge-success',
            self::Partial     => 'badge-warning',
            self::Failed      => 'badge-error',
        };
    }
}
