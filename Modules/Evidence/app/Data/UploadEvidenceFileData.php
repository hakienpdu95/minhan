<?php

namespace Modules\Evidence\Data;

use Modules\Evidence\Enums\EvidenceCategory;
use Modules\Evidence\Enums\EvidenceSourceCategory;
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

        #[Required, Enum(EvidenceSourceCategory::class)]
        public readonly string $source_category,

        public readonly array $files,

        #[Nullable, Uuid]
        public readonly ?string $resubmitted_from_evidence_id = null,

        #[Nullable, Uuid]
        public readonly ?string $organization_id = null,
    ) {}

    public static function rules(): array
    {
        return [
            'files'   => ['required', 'array', 'min:1'],
            'files.*' => ['file', 'max:51200'],
        ];
    }

    public static function messages(): array
    {
        return [
            'title.required'             => 'Vui lòng nhập tên minh chứng.',
            'evidence_category.required' => 'Vui lòng chọn loại minh chứng.',
            'source_category.required'   => 'Vui lòng chọn nguồn gốc minh chứng.',
            'files.required'             => 'Vui lòng chọn ít nhất 1 tệp minh chứng.',
            'files.*.max'                => 'Mỗi tệp không được vượt quá 50MB.',
        ];
    }
}
