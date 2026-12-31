<?php

namespace Modules\Evidence\Data;

use Illuminate\Validation\Rule;
use Modules\Evidence\Enums\EvidenceVerificationMethod;
use Modules\Evidence\Enums\EvidenceVerificationStatus;
use Spatie\LaravelData\Attributes\Validation\Enum;
use Spatie\LaravelData\Attributes\Validation\Nullable;
use Spatie\LaravelData\Data;

class VerifyEvidenceData extends Data
{
    public function __construct(
        public readonly string $verification_status,

        // Màn hình chỉ có người duyệt; giá trị khác dành cho việc máy làm.
        #[Enum(EvidenceVerificationMethod::class)]
        public readonly string $verification_method = EvidenceVerificationMethod::ManualReview->value,

        public readonly ?string $transition_reason = null,

        #[Nullable]
        public readonly ?string $expiry_date = null,

        #[Nullable]
        public readonly ?string $internal_notes = null,
    ) {}

    public static function rules(): array
    {
        return [
            'verification_status' => ['required', Rule::enum(EvidenceVerificationStatus::class)],
            'transition_reason'   => [
                Rule::requiredIf(fn () => in_array(request('verification_status'), ['rejected', 'revoked'], true)),
                'nullable', 'string', 'max:255',
            ],
            'expiry_date'         => ['nullable', 'date', 'after_or_equal:today'],
        ];
    }

    public static function messages(): array
    {
        return [
            'verification_status.required' => 'Vui lòng chọn kết quả xác minh.',
            'expiry_date.after_or_equal'    => 'Ngày hết hiệu lực phải từ hôm nay trở đi.',
            'transition_reason.required'    => 'Vui lòng nhập lý do khi từ chối hoặc thu hồi.',
        ];
    }
}
