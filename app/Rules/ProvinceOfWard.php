<?php

namespace App\Rules;

use App\Models\Ward;
use Closure;
use Illuminate\Contracts\Validation\DataAwareRule;
use Illuminate\Contracts\Validation\ValidationRule;

/** Đặt ở province_code: tỉnh phải khớp với ward_code đi cùng. Tỉnh không lưu riêng, vì mỗi mã xã chỉ thuộc một tỉnh. */
class ProvinceOfWard implements DataAwareRule, ValidationRule
{
    private array $data = [];

    public function setData(array $data): static
    {
        $this->data = $data;

        return $this;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $ward = $this->data['ward_code'] ?? null;
        if ($problem = Ward::provinceProblem((string) $value, is_string($ward) ? $ward : null)) {
            $fail($problem);
        }
    }
}
