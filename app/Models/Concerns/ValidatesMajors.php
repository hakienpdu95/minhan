<?php

namespace App\Models\Concerns;

use App\Enums\EducationLevel;
use App\Models\AcademicMajor;
use DomainException;

trait ValidatesMajors
{
    /** @param  list<EducationLevel>  $levels  trình độ được phép */
    private static function assertMajor(string $majorId, array $levels, string $message): void
    {
        $found = AcademicMajor::whereKey($majorId)->where('major_level', AcademicMajor::ASSIGNABLE_LEVEL)->where('is_active', true)
            ->whereIn('education_level', array_column($levels, 'value'))->exists();

        $found || throw new DomainException($message);
    }
}
