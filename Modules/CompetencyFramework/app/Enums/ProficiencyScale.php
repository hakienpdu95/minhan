<?php

namespace Modules\CompetencyFramework\Enums;

/** 05 cấp độ chuẩn năng lực dùng chung cho mọi bộ chuẩn, theo Phụ biểu 6 của Đề án. Chưa đủ dữ liệu thì không có cấp độ nào. */
enum ProficiencyScale: int
{
    case Aware      = 1;
    case Practicing = 2;
    case Proficient = 3;
    case Expert     = 4;
    case Leading    = 5;

    public function code(): string
    {
        return 'L' . $this->value;
    }

    public function label(): string
    {
        return match ($this) {
            self::Aware      => 'Nhận biết',
            self::Practicing => 'Thực hành',
            self::Proficient => 'Thành thạo',
            self::Expert     => 'Chuyên gia',
            self::Leading    => 'Dẫn dắt và đổi mới sáng tạo',
        };
    }

    public function standard(): string
    {
        return match ($this) {
            self::Aware      => 'Có kiến thức nền tảng',
            self::Practicing => 'Thực hiện được công việc cơ bản',
            self::Proficient => 'Làm việc độc lập',
            self::Expert     => 'Quản lý, hướng dẫn, giải quyết vấn đề phức tạp',
            self::Leading    => 'Lãnh đạo, kiến tạo và chuyển giao tri thức',
        };
    }

    /** Khả năng tham gia thị trường lao động ở cấp độ này. */
    public function labourMarket(): string
    {
        return match ($this) {
            self::Aware      => 'Học tập, định hướng nghề nghiệp',
            self::Practicing => 'Lao động sơ cấp, nhân viên mới',
            self::Proficient => 'Chuyên viên, kỹ thuật viên',
            self::Expert     => 'Chuyên gia, quản lý',
            self::Leading    => 'Lãnh đạo, chuyên gia cao cấp',
        };
    }
}
