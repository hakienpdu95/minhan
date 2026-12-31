<?php

namespace App\Models;

use App\Enums\IndicatorCalculation as Calculation;
use App\Enums\ReportingPeriodStatus;
use App\Models\Concerns\BelongsToReportingPeriod;
use App\Services\IndicatorRecorder;
use App\Support\IndicatorFormulas;
use DomainException;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Lưu tử số và mẫu số gốc; kết quả luôn tính từ hai số này nên không thể lệch nhau. Là số thật, chưa ẩn nhóm ít người: mọi trang đọc qua
 * IndicatorBoard. Trạng thái công thức do model tự chép từ chỉ tiêu lúc lưu, không gán từ ngoài.
 */
class IndicatorValue extends Model
{
    use BelongsToReportingPeriod;
    use HasUuids;

    public const TRACKING = 'tracking';

    public const APPROVED = 'approved';

    public const LABELS = [self::TRACKING => 'Số theo dõi, công thức chưa phê duyệt chính thức', self::APPROVED => 'Công thức đã phê duyệt'];

    protected $fillable = [
        'indicator_id', 'period_id', 'province_code', 'dimension_type', 'dimension_key',
        'numerator', 'denominator', 'covered_count', 'population_count', 'is_synthetic', 'details', 'data_source_id', 'import_batch_id',
    ];

    protected $attributes = ['dimension_type' => 'total', 'dimension_key' => 'total', 'denominator' => null, 'covered_count' => null, 'population_count' => null, 'is_synthetic' => false, 'details' => null, 'import_batch_id' => null];

    protected function casts(): array
    {
        return ['numerator' => 'decimal:4', 'denominator' => 'decimal:4', 'covered_count' => 'integer', 'population_count' => 'integer', 'is_synthetic' => 'boolean', 'details' => 'array'];
    }

    protected static function booted(): void
    {
        static::saving(function (self $value) {
            $indicator = Indicator::findOrFail($value->indicator_id);
            $computed  = IndicatorFormulas::find($indicator->code) !== null;
            $approved  = $indicator->isApproved();

            if (! $approved && ! $computed) {
                throw new DomainException("Công thức của chỉ tiêu {$indicator->code} chưa được phê duyệt.");
            }
            // Chỉ số hệ thống tự tính được để trống mẫu số khi mẫu số bằng 0: khi đó là "chưa tính được".
            if (! $computed && ($indicator->calculation === Calculation::Ratio) !== ($value->denominator !== null)) {
                throw new DomainException("Chỉ tiêu {$indicator->code}: mẫu số chỉ dùng, và bắt buộc, với công thức tỷ lệ.");
            }
            if ($value->denominator !== null && bccomp($value->denominator, '0', 4) <= 0) {
                throw new DomainException('Mẫu số phải lớn hơn 0.');
            }
            if ($value->isDirty(['formula_status', 'approval_ref', 'approved_by'])) {
                throw new DomainException('Trạng thái công thức do hệ thống chép từ chỉ tiêu, không gán được.');
            }
            if (! $value->exists) {
                $value->setRawAttributes([...$value->getAttributes(), 'formula_status' => $approved ? self::APPROVED : self::TRACKING,
                    'approval_ref' => $approved ? $indicator->formula_approved_basis : null, 'approved_by' => $approved ? $indicator->formula_approved_by : null]);
            }
        });
    }

    /** Giá trị hệ thống tự tính được lưu lúc kỳ đang chờ duyệt, ngay trước khi chốt; giá trị nhập tay chỉ ghi vào kỳ nháp. */
    protected function assertPeriodsEditable(): void
    {
        if (! $this->exists && ReportingPeriod::whereKey($this->period_id)->value('status') === ReportingPeriodStatus::Pending && $this->dataSource?->code === IndicatorRecorder::SOURCE) {
            return;
        }
        ReportingPeriod::findMany(array_filter(array_unique([$this->getRawOriginal('period_id'), $this->period_id])))->each->assertEditable();
    }

    /** null = chưa tính được vì mẫu số bằng 0. */
    protected function result(): Attribute
    {
        return Attribute::get(function (): ?string {
            $formula = IndicatorFormulas::find($this->indicator->code);
            if ($formula !== null && $this->denominator === null) {
                return null;
            }
            $raw = bcmul($this->numerator, (string) ($formula['multiplier'] ?? $this->indicator->multiplier), 8);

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
