<?php

namespace Modules\RoleProfile\Support;

use App\Enums\EducationLevel;
use App\Models\AcademicMajor;
use Illuminate\Validation\Rule;
use Modules\RoleProfile\Enums\RequirementType;
use Modules\RoleProfile\Models\JobCategory;

/** Quy tắc nhập chung cho điều kiện của vị trí và thông tin ứng viên khai: loại nào chỉ giữ cột của loại đó. */
final class QualificationRules
{
    /** Ô của từng loại; ô thuộc loại khác bị bỏ, không lưu lẫn. */
    private const COLUMNS = [
        'education'   => ['education_level', 'academic_major_id'],
        'certificate' => ['language_certificate_id', 'name'],
        'experience'  => ['job_category_id', 'min_months'],
        'other'       => ['name'],
    ];

    /** @param list<RequirementType> $types */
    public static function rules(array $types): array
    {
        return [
            'type'                            => ['required', Rule::in(array_column($types, 'value'))],
            'education_level'                 => ['nullable', 'required_if:type,education', Rule::enum(EducationLevel::class)],
            'academic_major_id'               => ['nullable', 'uuid', Rule::exists('academic_majors', 'id')->where('is_active', true)->whereIn('major_level', [2, AcademicMajor::ASSIGNABLE_LEVEL])],
            'language_certificate_id' => ['nullable', 'uuid', Rule::exists('foreign_language_certificates', 'id')->where('is_active', true)],
            'job_category_id'                 => ['nullable', 'uuid', Rule::exists('job_categories', 'id')->whereNull('deleted_at')->whereIn('level_depth', JobCategory::ASSIGNABLE_LEVELS)],
            'name'                            => ['nullable', 'required_if:type,other', Rule::requiredIf(fn () => request('type') === 'certificate' && ! request('language_certificate_id')), 'string', 'max:255'],
        ];
    }

    public static function messages(): array
    {
        return [
            'type.*'                        => 'Chọn loại.',
            'education_level.*'             => 'Chọn trình độ.',
            'academic_major_id.*'           => 'Ngành đã chọn không còn trong danh mục.',
            'job_category_id.*'             => 'Nghề đã chọn không có trong danh mục.',
            'language_certificate_id.*' => 'Chứng chỉ đã chọn không còn trong danh mục.',
            'name.required'                 => 'Chọn chứng chỉ trong danh mục hoặc nhập tên.',
            'name.required_if'              => 'Nhập nội dung điều kiện.',
        ];
    }

    /** @return array<string, mixed> đủ các cột, cột không thuộc loại đã chọn là null */
    public static function only(array $data): array
    {
        $all  = array_unique(array_merge(...array_values(self::COLUMNS)));
        $keep = self::COLUMNS[$data['type']];
        if ($data['type'] === 'certificate' && ! empty($data['language_certificate_id'])) {
            $keep = ['language_certificate_id'];
        }

        return array_map(fn ($column) => in_array($column, $keep, true) ? $data[$column] ?? null : null, array_combine($all, $all));
    }
}
