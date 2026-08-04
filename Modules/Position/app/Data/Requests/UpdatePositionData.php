<?php

namespace Modules\Position\Data\Requests;

use App\Shared\Tenancy\TenantContext;
use Illuminate\Validation\Rule;
use Modules\Position\Enums\PositionStatus;
use Spatie\LaravelData\Attributes\Validation\IntegerType;
use Spatie\LaravelData\Attributes\Validation\Max;
use Spatie\LaravelData\Attributes\Validation\Min;
use Spatie\LaravelData\Attributes\Validation\Nullable;
use Spatie\LaravelData\Attributes\Validation\Required;
use Spatie\LaravelData\Attributes\Validation\StringType;
use Spatie\LaravelData\Data;

class UpdatePositionData extends Data
{
    public function __construct(
        #[Required, IntegerType]
        public readonly int $department_id,

        #[Nullable, IntegerType]
        public readonly ?int $job_title_id,

        #[Nullable, IntegerType]
        public readonly ?int $manager_position_id,

        #[Required, StringType, Max(50)]
        public readonly string $code,

        #[Required, StringType, Max(255)]
        public readonly string $title,

        #[Required, IntegerType, Min(1)]
        public readonly int $headcount,

        public readonly PositionStatus $status,

        #[Nullable]
        public readonly ?string $effective_from,

        #[Nullable]
        public readonly ?string $effective_to,
    ) {}

    public static function rules(): array
    {
        $orgId     = TenantContext::getOrganizationId();
        $currentId = request()->route('position')?->id;

        return [
            'code' => [
                'required', 'string', 'max:50',
                Rule::unique('positions', 'code')->where('organization_id', $orgId)->whereNull('deleted_at')->ignore($currentId),
            ],
            'department_id' => [
                'required', 'integer',
                Rule::exists('departments', 'id')->where('organization_id', $orgId)->whereNull('deleted_at'),
            ],
            'job_title_id' => [
                'nullable', 'integer',
                Rule::exists('job_titles', 'id')->where('organization_id', $orgId),
            ],
            'manager_position_id' => [
                'nullable', 'integer',
                Rule::exists('positions', 'id')->where('organization_id', $orgId)->whereNull('deleted_at'),
            ],
            'effective_from' => ['nullable', 'date'],
            'effective_to'   => ['nullable', 'date', 'after_or_equal:effective_from'],
        ];
    }
}
