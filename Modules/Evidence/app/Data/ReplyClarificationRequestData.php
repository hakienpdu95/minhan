<?php

namespace Modules\Evidence\Data;

use Illuminate\Http\UploadedFile;
use Spatie\LaravelData\Attributes\Validation\Required;
use Spatie\LaravelData\Attributes\Validation\StringType;
use Spatie\LaravelData\Data;

class ReplyClarificationRequestData extends Data
{
    public function __construct(
        #[Required, StringType]
        public readonly string $content,

        public readonly ?UploadedFile $file = null,
    ) {}

    public static function rules(): array
    {
        return [
            'file' => ['nullable', 'file', 'max:51200'],
        ];
    }

    public static function messages(): array
    {
        return [
            'content.required' => 'Vui lòng nhập nội dung phản hồi.',
            'file.max'          => 'Tệp không được vượt quá 50MB.',
        ];
    }
}
