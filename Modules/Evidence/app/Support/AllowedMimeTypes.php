<?php

namespace Modules\Evidence\Support;

class AllowedMimeTypes
{
    private const LIST = [
        'application/pdf',
        'image/jpeg',
        'image/png',
        'image/webp',
        'application/msword',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    ];

    public static function isAllowed(?string $mimeType): bool
    {
        return $mimeType !== null && in_array($mimeType, self::LIST, true);
    }
}
