<?php

namespace App\Models;

use App\Enums\IndicatorCalculation as Calculation;
use App\Models\Concerns\BelongsToReportingPeriod;
use DomainException;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Lưu tử số và mẫu số gốc; kết quả luôn tính từ hai số này nên không thể lệch nhau. */
class IndicatorValue extends Model
{
    use BelongsToReportingPeriod;
    use HasUuids;

    protected $fillable = [
        'indicator_id', 'period_id', 'province_code', 'dimension_type', 'dimension_key',
        'numerator', 'denominator', 'data_source_id', 'import_batch_id',
    ];

    protected $attributes = ['dimension_type' => 'total', 'dimension_key' => 'total', 'denominator' => null];

    protected function casts(): array
    {
        return ['numerator' => 'decimal:4', 'denominator' => 'decimal:4'];
    }

    protected static function booted(): void
    {
        static::saving(function (self $value) {
            $indicator = Indicator::findOrFail($value->indicator_id);

            if ($indicator->formula_approved_basis === null) {
                throw new DomainException("Công thức của chỉ tiêu {$indicator->code} chưa được phê duyệt.");
            }
            if (($indicator->calculation === Calculation::Ratio) !== ($value->denominator !== null)) {
                throw new DomainException("Chỉ tiêu {$indicator->code}: mẫu số chỉ dùng, và bắt buộc, với công thức tỷ lệ.");
            }
            if ($value->denominator !== null && bccomp($value->denominator, '0', 4) <= 0) {
                throw new DomainException('Mẫu số phải lớn hơn 0.');
            }
        });
    }

    protected function result(): Attribute
    {
        return Attribute::get(function (): string {
            $raw = bcmul($this->numerator, $this->indicator->multiplier, 8);

            return bcround($this->denominator === null ? $raw : bcdiv($raw, $this->denominator, 12), 4);
        });
    }

    public function indicator(): BelongsTo
    {
        return $this->belongsTo(Indicator::class);
    }

    public function dataSource(): BelongsTo
    {
        return $this->belongsTo(DataSource::class);
    }
}
