<?php

namespace App\Enums;

enum EducationLevel: string
{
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
            self::Elementary          => 'Sơ cấp',
            self::VocationalSecondary => 'Trung học nghề',
            self::Intermediate        => 'Trung cấp',
            self::College             => 'Cao đẳng',
            self::Bachelor            => 'Đại học',
            self::Master              => 'Thạc sĩ',
            self::Doctorate           => 'Tiến sĩ',
        };
    }

    /** Các trình độ giáo dục nghề nghiệp, dùng cho nhu cầu học nghề. */
    public static function vocational(): array
    {
        return [self::Elementary, self::VocationalSecondary, self::Intermediate, self::College];
    }

    /** Độ dài mã của nhóm cấp 1, nhóm cấp 2 và ngành/nghề. */
    public function codeLengths(): array
    {
        return match ($this) {
            self::Elementary => [1 => 2, 2 => 4, 3 => 7],
            self::VocationalSecondary, self::Intermediate, self::College => [1 => 2, 2 => 4, 3 => 6],
            default => [1 => 3, 2 => 5, 3 => 7],
        };
    }

    public static function labels(): array
    {
        return array_column(array_map(fn (self $l) => [$l->value, $l->label()], self::cases()), 1, 0);
    }
}
