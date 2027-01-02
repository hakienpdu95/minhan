<?php

namespace Modules\Evidence\Data;

use Modules\Evidence\Enums\EvidenceCategory;
use Modules\Evidence\Enums\EvidenceSourceCategory;
use Modules\Evidence\Rules\SafeEvidenceFile;
use Modules\Evidence\Support\AllowedMimeTypes;
use Illuminate\Validation\Rule;
use Spatie\LaravelData\Attributes\Validation\Enum;
use Spatie\LaravelData\Attributes\Validation\Max;
use Spatie\LaravelData\Attributes\Validation\Nullable;
use Spatie\LaravelData\Attributes\Validation\Required;
use Spatie\LaravelData\Attributes\Validation\StringType;
use Spatie\LaravelData\Attributes\Validation\Uuid;
use Spatie\LaravelData\Data;

class UploadEvidenceFileData extends Data
{
    public function __construct(
        #[Required, StringType, Max(255)]
        public readonly string $title,

        #[Required, Enum(EvidenceCategory::class)]
        public readonly string $evidence_category,

        #[Required]
        public readonly string $source_category,

        public readonly array $files,

        #[Nullable, Uuid]
        public readonly ?string $resubmitted_from_evidence_id = null,

        #[Nullable, Uuid]
        public readonly ?string $organization_id = null,

        #[Nullable, Uuid]
        public readonly ?string $criterion_id = null,

        // Bắt buộc ở biểu mẫu nộp; minh chứng cũ không có.
        public readonly ?string $description = null,
    ) {}

    public static function rules(): array
    {
        return [
            'description'     => ['required', 'string', 'max:2000'],
            'source_category' => ['required', Rule::in(array_column(EvidenceSourceCategory::forSubmitter(), 'value'))],
            'files'           => ['required', 'array', 'min:1', 'max:10'],
            'files.*'         => ['bail', 'file', 'max:' . AllowedMimeTypes::MAX_KB, new SafeEvidenceFile],
        ];
    }

    public static function messages(): array
    {
        return [
            'title.required'             => 'Vui lòng nhập tên minh chứng.',
            'description.required'       => 'Vui lòng mô tả minh chứng cho thấy điều gì.',
            'description.max'            => 'Mô tả dài quá 2.000 ký tự.',
            'evidence_category.required' => 'Vui lòng chọn loại minh chứng.',
            'source_category.required'   => 'Vui lòng chọn nguồn gốc minh chứng.',
            'files.required'             => 'Vui lòng chọn ít nhất 1 tệp minh chứng.',
            'source_category.in'         => 'Nguồn gốc minh chứng không hợp lệ.',
            'files.max'                  => 'Mỗi minh chứng tối đa 10 tệp.',
            'files.*.max'                => 'Mỗi tệp không được vượt quá 50MB.',
        ];
    }
}
