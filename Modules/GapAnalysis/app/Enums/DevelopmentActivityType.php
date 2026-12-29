<?php

namespace Modules\GapAnalysis\Enums;

enum DevelopmentActivityType: string
{
    case Course        = 'course';
    case PracticalTask = 'practical_task';
    case Mentoring     = 'mentoring';
    case Project       = 'project';
    case Improvement   = 'process_improvement';

    public function label(): string
    {
        return match ($this) {
            self::Course        => 'Khóa học, mô-đun',
            self::PracticalTask => 'Nhiệm vụ thực tế',
            self::Mentoring     => 'Kèm cặp',
            self::Project       => 'Dự án',
            self::Improvement   => 'Cải tiến quy trình',
        };
    }
}
