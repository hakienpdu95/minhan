<?php

namespace Modules\CompetencyFramework\Data;

use Modules\CompetencyFramework\Models\CompetencyFramework;
use Spatie\LaravelData\Attributes\Validation\Max;
use Spatie\LaravelData\Attributes\Validation\Nullable;
use Spatie\LaravelData\Attributes\Validation\Regex;
use Spatie\LaravelData\Attributes\Validation\Required;
use Spatie\LaravelData\Attributes\Validation\StringType;
use Spatie\LaravelData\Attributes\Validation\Unique;
use Spatie\LaravelData\Data;

class StoreCompetencyFrameworkData extends Data
{
    public function __construct(
        #[Required, StringType, Max(50), Regex('/^(?!MAU-)[A-Za-z0-9][A-Za-z0-9._-]*$/Di'), Unique('competency_frameworks', 'code')]
        public readonly string $code,

        #[Required, StringType, Max(255)]
        public readonly string $name,

        #[Required, StringType, Max(20), Regex('/^[A-Za-z0-9][A-Za-z0-9._-]*$/D')]
        public readonly string $version,

        /** CompetencyFramework::SHARED hoặc id tổ chức. */
        public readonly string $owner,

        #[Nullable, StringType]
        public readonly ?string $description = null,
    ) {}

    public static function rules(): array
    {
        return ['owner' => ['required', CompetencyFramework::ownerRule()]];
    }

    public static function messages(): array
    {
        return [
            'owner.*'       => 'Chọn tổ chức của khung, hoặc dùng chung.',
            'code.required' => 'Vui lòng nhập mã khung.',
            'code.unique'   => 'Mã khung này đã có. Muốn sửa khung đó, hãy mở khung và tạo phiên bản mới.',
            'code.regex'    => 'Mã khung chỉ gồm chữ không dấu, số, dấu chấm, gạch ngang; tiền tố MAU- dành cho dữ liệu mẫu.',
            'version.regex' => 'Số phiên bản chỉ gồm chữ không dấu, số, dấu chấm, gạch ngang.',
            'name.required' => 'Vui lòng nhập tên khung.',
        ];
    }
}
