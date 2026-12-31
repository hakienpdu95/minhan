<?php

namespace Modules\Organization\Data\Requests;

use App\Enums\OrganizationType;
use App\Shared\Tenancy\Enums\OrganizationStatus;
use Modules\Organization\Data\Requests\Concerns\ValidatesOrganizationReferences;
use Illuminate\Validation\Rule;
use Spatie\LaravelData\Attributes\Validation\Email;
use Spatie\LaravelData\Attributes\Validation\Exists;
use Spatie\LaravelData\Attributes\Validation\Max;
use Spatie\LaravelData\Attributes\Validation\Nullable;
use Spatie\LaravelData\Attributes\Validation\Regex;
use Spatie\LaravelData\Attributes\Validation\Required;
use Spatie\LaravelData\Attributes\Validation\Size;
use Spatie\LaravelData\Attributes\Validation\StringType;
use Spatie\LaravelData\Attributes\Validation\Url;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Support\Validation\ValidationContext;

class UpdateOrganizationData extends Data
{
    use ValidatesOrganizationReferences;

    public function __construct(
        #[Required, StringType, Max(255)]
        public readonly string $name,

        #[Nullable, StringType, Max(255), Regex('/^[a-z0-9\-]+$/')]
        public readonly ?string $slug,

        public readonly OrganizationStatus $status,

        public readonly ?OrganizationType $org_type,

        #[Nullable, Exists('organizations', 'id')]
        public readonly ?string $parent_id,

        public readonly string $tax_code,

        #[Nullable, StringType, Max(20)]
        public readonly ?string $phone,

        #[Nullable, Email, Max(255)]
        public readonly ?string $email,

        #[Nullable, Url, Max(255)]
        public readonly ?string $website,

        public readonly ?string $industry_sector_id,

        public readonly ?string $industrial_zone_id,

        public readonly ?string $ownership_type_id,

        #[Nullable, StringType]
        public readonly ?string $description,

        #[Nullable, StringType, Max(500)]
        public readonly ?string $logo_path,

        #[Required, StringType, Size(2), Exists('provinces', 'province_code')]
        public readonly string $province_code,

        public readonly string $ward_code,

        #[Nullable, StringType]
        public readonly ?string $full_address = null,

        #[Nullable, StringType, Max(500)]
        public readonly ?string $address = null,

        #[Nullable, StringType, Max(100)]
        public readonly ?string $city = null,

        #[Nullable, StringType, Size(2)]
        public readonly ?string $country = 'VN',

        #[Nullable, StringType, Max(20)]
        public readonly ?string $postal_code = null,
    ) {}

    public static function rules(ValidationContext $context): array
    {
        $currentId = request()->route('organization')?->id;

        return [
            ...self::referenceRules($context->payload, $currentId),
            'slug' => [
                'nullable', 'string', 'max:255', 'regex:/^[a-z0-9\-]+$/',
                Rule::unique('organizations', 'slug')->ignore($currentId),
            ],
            'parent_id' => [
                'nullable', 'uuid',
                Rule::notIn([$currentId]),
            ],
        ];
    }
}
