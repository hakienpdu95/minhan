<?php

namespace Modules\Organization\Data\Requests\Concerns;

use App\Models\IndustrySector;
use Illuminate\Validation\Rule;

/** Ràng buộc MST, địa bàn và ngành kinh tế dùng chung cho form tạo/sửa tổ chức. */
trait ValidatesOrganizationReferences
{
    protected static function referenceRules(array $payload, ?string $ignoreId = null): array
    {
        return [
            // 10 số cho doanh nghiệp, 10-3 số cho đơn vị phụ thuộc. Tổ chức đã xóa mềm vẫn giữ MST.
            'tax_code' => [
                'required', 'string', 'regex:/^\d{10}(-\d{3})?$/D',
                Rule::unique('organizations', 'tax_code')->ignore($ignoreId),
            ],
            'ward_code' => [
                'required', 'string', 'size:5',
                Rule::exists('wards', 'ward_code')
                    ->where('province_code', $payload['province_code'] ?? null)
                    ->where('is_active', true),
            ],
            'industrial_zone_id' => [
                'nullable', 'uuid',
                Rule::exists('industrial_zones', 'id')
                    ->where('province_code', $payload['province_code'] ?? null)
                    ->where('is_active', true),
            ],
            'ownership_type_id' => ['nullable', 'uuid', Rule::exists('ownership_types', 'id')],
            'industry_sector_id' => [
                'nullable', 'uuid',
                Rule::exists('industry_sectors', 'id')
                    ->where('is_active', true)
                    ->whereIn('level', IndustrySector::ASSIGNABLE_LEVELS),
            ],
        ];
    }

    public static function messages(): array
    {
        return [
            'tax_code.regex'            => 'Mã số thuế gồm 10 chữ số, hoặc dạng 0123456789-001 cho đơn vị phụ thuộc.',
            'tax_code.unique'           => 'Mã số thuế này đã được dùng cho một tổ chức khác (kể cả tổ chức đã xóa).',
            'ward_code.exists'          => 'Phường/xã không thuộc tỉnh/thành phố đã chọn.',
            'industrial_zone_id.exists' => 'Khu công nghiệp không thuộc tỉnh/thành phố đã chọn.',
            'industry_sector_id.exists' => 'Vui lòng chọn ngành kinh tế cấp 4 hoặc cấp 5 trong danh mục.',
        ];
    }
}
