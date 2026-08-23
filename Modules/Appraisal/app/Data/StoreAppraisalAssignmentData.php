<?php

namespace Modules\Appraisal\Data;

use Spatie\LaravelData\Attributes\Validation\Date;
use Spatie\LaravelData\Attributes\Validation\Enum;
use Spatie\LaravelData\Attributes\Validation\Exists;
use Spatie\LaravelData\Attributes\Validation\Required;
use Spatie\LaravelData\Attributes\Validation\Uuid;
use Spatie\LaravelData\Data;
use Modules\Appraisal\Enums\AssessmentMethod;

class StoreAppraisalAssignmentData extends Data
{
    public function __construct(
        #[Required, Uuid, Exists('persons', 'id')]
        public readonly string $subject_person_id,

        #[Required, Uuid, Exists('persons', 'id')]
        public readonly string $assessor_person_id,

        #[Required, Uuid, Exists('role_profiles', 'id')]
        public readonly string $role_profile_id,

        #[Required, Enum(AssessmentMethod::class)]
        public readonly string $assessment_method,

        #[Required, Uuid, Exists('competency_frameworks', 'id')]
        public readonly string $framework_version_id,

        #[Required, Date]
        public readonly string $due_date,
    ) {}

    public static function messages(): array
    {
        return [
            'subject_person_id.required'   => 'Vui lòng chọn người được đánh giá.',
            'assessor_person_id.required'  => 'Vui lòng chọn người chấm.',
            'role_profile_id.required'     => 'Vui lòng chọn Hồ sơ vị trí.',
            'assessment_method.required'   => 'Vui lòng chọn phương pháp đánh giá.',
            'framework_version_id.required' => 'Vui lòng chọn phiên bản khung năng lực.',
            'due_date.required'            => 'Vui lòng chọn hạn chót.',
        ];
    }
}
