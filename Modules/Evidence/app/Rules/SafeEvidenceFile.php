<?php

namespace Modules\Evidence\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;
use Modules\Evidence\Support\AllowedMimeTypes;

/** Dùng cho mọi chỗ nhận tệp minh chứng: lúc nộp và lúc trả lời yêu cầu làm rõ. */
class SafeEvidenceFile implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! $value instanceof UploadedFile || ! $value->isValid()) {
            $fail('Không tải được tệp lên. Hãy chọn lại tệp.');

            return;
        }
        $name = $value->getClientOriginalName();
        if (mb_strlen($name) > 200 || preg_match('/[\x00-\x1F\x7F]/', $name)) {
            $fail('Tên tệp quá dài hoặc có ký tự lạ. Hãy đổi tên tệp rồi nộp lại.');

            return;
        }
        // Đọc định dạng từ chính nội dung tệp; giá trị trình duyệt khai không dùng được.
        $realMime = (new \finfo(FILEINFO_MIME_TYPE))->file($value->getRealPath()) ?: null;
        if ($problem = AllowedMimeTypes::problem($name, $realMime, $value->getRealPath())) {
            $fail($problem);
        }
    }
}
