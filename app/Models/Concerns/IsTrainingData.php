<?php

namespace App\Models\Concerns;

use App\Models\AcademicMajor;
use App\Models\DataSource;
use App\Shared\Tenancy\Traits\BelongsToOrganization;
use DomainException;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Phần chung của số liệu do cơ sở đào tạo khai theo kỳ. */
trait IsTrainingData
{
    use BelongsToOrganization;
    use BelongsToReportingPeriod;
    use HasUuids;
    use ValidatesMajors;

    /** Số nguyên từ 0 đến 999.999, hoặc null nếu chưa có số liệu. */
    private function assertCounts(array $columns): void
    {
        foreach ($columns as $column => $label) {
            if ($this->{$column} !== null && ($this->{$column} < 0 || $this->{$column} > 999_999)) {
                throw new DomainException("{$label} phải từ 0 đến 999.999.");
            }
        }
    }

    public function academicMajor(): BelongsTo
    {
        return $this->belongsTo(AcademicMajor::class);
    }

    public function dataSource(): BelongsTo
    {
        return $this->belongsTo(DataSource::class);
    }
}
