<?php

namespace Modules\RoleProfile\Enums;

enum AdministrativeSkillLevel: int
{
    case Level1 = 1;
    case Level2 = 2;
    case Level3 = 3;
    case Level4 = 4;
    case Level5 = 5;

    public function description(): string
    {
        return match ($this) {
            self::Level1 => 'Nhiệm vụ đơn giản, chỉ đòi hỏi sức khỏe, biết tính toán.',
            self::Level2 => 'Nhiệm vụ đòi hỏi biết về chuyên môn của công việc, có trình độ chuyên môn nhất định tương đương sơ cấp.',
            self::Level3 => 'Nhiệm vụ phức tạp hơn, đòi hỏi chuyên môn cao hơn cấp độ kỹ năng 2, tương ứng với trình độ trung cấp hoặc cao đẳng.',
            self::Level4 => 'Nhiệm vụ phức tạp, đòi hỏi có chuyên môn sâu, tương ứng với trình độ đại học.',
            self::Level5 => 'Nhiệm vụ phức tạp nhất, đòi hỏi có chuyên môn sâu, rộng, tương ứng với trình độ sau đại học.',
        };
    }

    public static function fromCsv(?string $csv): array
    {
        if ($csv === null || $csv === '') {
            return [];
        }

        return collect(explode(',', $csv))
            ->map(fn (string $v) => self::tryFrom((int) trim($v)))
            ->filter()
            ->values()
            ->all();
    }
}
