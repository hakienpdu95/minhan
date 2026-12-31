<?php

namespace Modules\Evidence\Support;

class AllowedMimeTypes
{
    /** Chữ hiện trên màn hình nộp và phần mở rộng ô chọn tệp cho chọn; đổi LIST thì đổi cả hai. */
    public const LABEL = 'PDF, Word (doc, docx), ảnh (jpg, png, webp)';

    public const EXTENSIONS = '.pdf,.doc,.docx,.jpg,.jpeg,.png,.webp';

    private const LIST = [
        'application/pdf',
        'image/jpeg',
        'image/png',
        'image/webp',
        'application/msword',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    ];

    public static function rule(): string
    {
        return 'mimetypes:' . implode(',', self::LIST);
    }

    public static function isAllowed(?string $mimeType): bool
    {
        return $mimeType !== null && in_array($mimeType, self::LIST, true);
    }
}
