<?php

namespace App\Services\Import;

use App\Enums\EducationLevel;
use App\Models\AcademicMajor;
use DomainException;
use Modules\RoleProfile\Models\JobCategory;

/** Tra mã danh mục trong file CSV; ô trống = null. */
trait ResolvesCatalogCodes
{
    private function job(string $code): ?string
    {
        return $code === '' ? null : (JobCategory::where('code', $code)->whereIn('level_depth', JobCategory::ASSIGNABLE_LEVELS)->value('id')
            ?? throw new DomainException('Mã nghề không có trong danh mục cấp 4-5.'));
    }

    /** Mã ngành GDNN dùng chung nhiều trình độ nên phải có trình độ mới xác định được ngành. */
    private function major(string $code, ?EducationLevel $level, string $missingLevel): ?string
    {
        if ($code === '') {
            return null;
        }

        return AcademicMajor::where('code', $code)->where('education_level', $level?->value ?? throw new DomainException("Cột {$missingLevel}."))
            ->where('major_level', AcademicMajor::ASSIGNABLE_LEVEL)->value('id')
            ?? throw new DomainException("Mã ngành {$code} không có trong danh mục ở trình độ {$level->label()}.");
    }

    /** @param  class-string<\BackedEnum>  $enum */
    private function enum(string $enum, array $row, string $column): ?\BackedEnum
    {
        return $row[$column] === '' ? null : ($enum::tryFrom($row[$column])
            ?? throw new DomainException("Cột {$column} chỉ nhận: " . implode(', ', array_column($enum::cases(), 'value')) . '.'));
    }
}
