<?php

namespace Modules\Evidence\Support;

/** Tệp minh chứng được nhận. Phần mở rộng và định dạng thật (đọc từ nội dung tệp) phải khớp nhau. */
class AllowedMimeTypes
{
    /** Chữ hiện trên màn hình nộp và phần mở rộng ô chọn tệp cho chọn; đổi TYPES thì đổi cả hai. */
    public const LABEL = 'PDF, Word (doc, docx), ảnh (jpg, png, webp)';

    public const EXTENSIONS = '.pdf,.doc,.docx,.jpg,.jpeg,.png,.webp';

    public const MAX_KB = 51200;

    private const TYPES = [
        'pdf'  => 'application/pdf',
        'jpg'  => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png'  => 'image/png',
        'webp' => 'image/webp',
        'doc'  => 'application/msword',
        'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    ];

    /** Không được xuất hiện ở bất kỳ phần nào của tên tệp, kể cả giữa tên như "a.php.pdf". */
    private const BLOCKED = [
        'html', 'htm', 'xhtml', 'shtml', 'svg', 'svgz', 'xml', 'js', 'mjs', 'php', 'php3', 'php4', 'php5', 'php7', 'php8', 'phtml', 'phar', 'phps', 'htaccess',
        'exe', 'dll', 'msi', 'com', 'scr', 'bat', 'cmd', 'ps1', 'vbs', 'vbe', 'wsf', 'hta', 'jar', 'sh', 'bash', 'py', 'pl', 'cgi', 'rb', 'asp', 'aspx', 'jsp', 'apk', 'elf', 'bin', 'lnk',
    ];

    public static function isAllowed(?string $mimeType): bool
    {
        return $mimeType !== null && in_array($mimeType, self::TYPES, true);
    }

    /** Phần mở rộng dùng khi lưu: lấy từ danh sách được nhận, không lấy nguyên chữ người nộp gửi. */
    public static function storedExtension(string $fileName): string
    {
        $extension = mb_strtolower(pathinfo($fileName, PATHINFO_EXTENSION));

        return isset(self::TYPES[$extension]) ? $extension : 'dat';
    }

    /** Vì sao không nhận tệp này, null nếu nhận được. $realMime phải đọc từ nội dung tệp, không phải giá trị trình duyệt khai. */
    public static function problem(string $fileName, ?string $realMime, string $path): ?string
    {
        $parts = array_map(fn (string $part) => mb_strtolower(trim($part)), explode('.', $fileName));
        if (array_intersect(array_slice($parts, 1), self::BLOCKED) !== []) {
            return 'Tệp "' . $fileName . '" có phần mở rộng không an toàn nên không nhận.';
        }
        $expected = self::TYPES[count($parts) > 1 ? end($parts) : ''] ?? null;
        if ($expected === null) {
            return 'Chỉ nhận ' . self::LABEL . '.';
        }
        if ($realMime !== $expected) {
            return 'Nội dung tệp "' . $fileName . '" không đúng với phần mở rộng. Chỉ nhận ' . self::LABEL . '.';
        }

        return $expected === self::TYPES['docx'] && self::hasMacro($path) ? 'Tệp "' . $fileName . '" có chứa macro nên không nhận. Hãy lưu lại thành docx không có macro hoặc PDF.' : null;
    }

    private static function hasMacro(string $path): bool
    {
        $zip = new \ZipArchive();
        if ($zip->open($path, \ZipArchive::RDONLY) !== true) {
            return true; // không đọc được thì không coi là an toàn
        }
        try {
            return $zip->locateName('vbaProject.bin', \ZipArchive::FL_NOCASE | \ZipArchive::FL_NODIR) !== false;
        } finally {
            $zip->close();
        }
    }
}
