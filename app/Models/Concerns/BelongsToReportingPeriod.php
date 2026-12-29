<?php

namespace App\Models\Concerns;

use App\Models\ReportingPeriod;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Dữ liệu theo kỳ (cột period_id): chỉ ghi, sửa, xóa được khi kỳ còn nháp. */
trait BelongsToReportingPeriod
{
    public static function bootBelongsToReportingPeriod(): void
    {
        static::saving(fn ($model) => $model->assertPeriodsEditable());
        static::deleting(fn ($model) => $model->assertPeriodsEditable());
    }

    /** Kiểm tra cả kỳ cũ lẫn kỳ mới, để không thể rút bản ghi ra khỏi một kỳ đã chốt. */
    protected function assertPeriodsEditable(): void
    {
        ReportingPeriod::findMany(array_filter(array_unique([$this->getRawOriginal('period_id'), $this->period_id])))
            ->each->assertEditable();
    }

    public function period(): BelongsTo
    {
        return $this->belongsTo(ReportingPeriod::class, 'period_id');
    }
}
