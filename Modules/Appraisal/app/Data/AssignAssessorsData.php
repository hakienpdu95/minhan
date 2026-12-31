<?php

namespace Modules\Appraisal\Data;

use Spatie\LaravelData\Attributes\Validation\Date;
use Spatie\LaravelData\Attributes\Validation\Nullable;
use Spatie\LaravelData\Attributes\Validation\Required;
use Spatie\LaravelData\Attributes\Validation\Uuid;
use Spatie\LaravelData\Data;

/** Giao một nhóm người cho một hoặc nhiều nguồn chấm trong một lần. */
class AssignAssessorsData extends Data
{
    public function __construct(
        /** @var list<string> */
        #[Required]
        public readonly array $subject_person_ids,

        #[Required, Date]
        public readonly string $due_date,

        #[Nullable, Uuid]
        public readonly ?string $manager_person_id = null,

        #[Nullable, Uuid]
        public readonly ?string $expert_person_id = null,

        public readonly bool $self = false,
    ) {}

    public static function rules(): array
    {
        return ['subject_person_ids' => ['required', 'array', 'min:1', 'max:200'], 'subject_person_ids.*' => ['uuid', 'distinct']];
    }

    public static function messages(): array
    {
        return [
            'subject_person_ids.required' => 'Vui lòng chọn người được đánh giá.',
            'due_date.required'           => 'Vui lòng chọn hạn chấm.',
        ];
    }
}
