<?php

namespace Modules\Evidence\Enums;

enum ClarificationRequestType: string
{
    case MissingFile = 'missing_file';
    case Unreadable = 'unreadable';
    case NeedMoreContext = 'need_more_context';

    public function label(): string
    {
        return match ($this) {
            self::MissingFile => 'Thiếu tài liệu đính kèm',
            self::Unreadable => 'Ảnh mờ/không đọc được',
            self::NeedMoreContext => 'Cần giải thích thêm bối cảnh',
        };
    }
}
