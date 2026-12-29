<?php

namespace App\Enums;

enum ImportBatchStatus: string
{
    case Processing          = 'processing';
    case Completed           = 'completed';
    case CompletedWithErrors = 'completed_with_errors';
    case Failed              = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::Processing          => 'Đang nạp',
            self::Completed           => 'Hoàn tất',
            self::CompletedWithErrors => 'Hoàn tất, có dòng lỗi',
            self::Failed              => 'Thất bại, không ghi dòng nào',
        };
    }
}
