<?php

namespace App\Enums;

use Modules\RoleProfile\Enums\AdministrativeSkillLevel;
use Modules\RoleProfile\Models\JobCategory;

/**
 * Trình độ chuyên môn kỹ thuật cao nhất. Đề án tính riêng "qua đào tạo" và "có bằng cấp, chứng chỉ" nên hai mức đầu
 * phải tách nhau; các mức còn lại trùng giá trị với EducationLevel để tra danh mục ngành đào tạo.
 */
enum QualificationLevel: string
{
    case Untrained           = 'untrained';
    case TrainedUncertified  = 'trained_uncertified';
    case Elementary          = 'elementary';
    case VocationalSecondary = 'vocational_secondary';
    case Intermediate        = 'intermediate';
    case College             = 'college';
    case Bachelor            = 'bachelor';
    case Master              = 'master';
    case Doctorate           = 'doctorate';

    public function label(): string
    {
        return match ($this) {
            self::Untrained          => 'Chưa qua đào tạo',
            self::TrainedUncertified => 'Đã qua đào tạo, không có bằng cấp, chứng chỉ',
            default                  => $this->educationLevel()->label(),
        };
    }

    /**
     * Trình độ thấp nhất tương ứng cấp kỹ năng của nghề theo QĐ 34/2020 (xem AdministrativeSkillLevel::description()).
     * Nhóm lãnh đạo và lực lượng vũ trang trải đủ 5 cấp nên không suy ra được.
     */
    public static function minimumForJob(JobCategory $job): ?self
    {
        $levels = $job->administrativeSkillLevels();
        if ($levels === [] || count($levels) === count(AdministrativeSkillLevel::cases())) {
            return null;
        }

        return match (min(array_column($levels, 'value'))) {
            1 => self::Untrained,
            2 => self::Elementary,
            3 => self::Intermediate,
            4 => self::Bachelor,
            5 => self::Master,
        };
    }

    /** null = không có bằng cấp nên không ghi ngành đào tạo. */
    public function educationLevel(): ?EducationLevel
    {
        return EducationLevel::tryFrom($this->value);
    }
}
