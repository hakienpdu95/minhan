<?php

namespace App\Models;

use App\Enums\IndicatorCalculation as Calculation;
use App\Support\IndicatorFormulas;
use DomainException;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Từ điển chỉ tiêu. Công thức để trống cho tới khi có văn bản phê duyệt (formula_approved_basis); trước đó giá trị hệ thống tự tính chỉ là
 * số theo dõi. Khi đã có giá trị theo công thức được duyệt thì không đổi công thức nữa — công thức mới là một mã chỉ tiêu mới.
 */
class Indicator extends Model
{
    use HasUuids;

    private const FORMULA_FIELDS = [
        'calculation', 'multiplier', 'numerator_definition', 'denominator_definition', 'unit', 'formula_approved_basis', 'formula_approved_by', 'formula_approved_at',
    ];

    protected $fillable = [
        'code', 'name', 'group_name', 'unit', 'baseline_text', 'baseline_year', 'target_text', 'target_year',
        'legal_basis', 'lead_agency', 'is_active',
    ];

    protected $attributes = ['multiplier' => 1, 'is_active' => true];

    protected function casts(): array
    {
        return ['calculation' => Calculation::class, 'multiplier' => 'decimal:4', 'is_active' => 'boolean', 'formula_approved_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::saving(function (self $indicator) {
            if ($indicator->exists && $indicator->isDirty(self::FORMULA_FIELDS) && $indicator->values()->where('formula_status', IndicatorValue::APPROVED)->exists()) {
                throw new DomainException("Chỉ tiêu {$indicator->code} đã có giá trị theo công thức được duyệt, không được đổi công thức hay đơn vị.");
            }
        });
    }

    public function approveFormula(
        Calculation $calculation, User $approver, string $basis, string $numerator, ?string $denominator = null, string $multiplier = '1',
    ): void {
        if (trim($basis) === '' || trim($numerator) === '') {
            throw new DomainException('Phải có văn bản phê duyệt và định nghĩa tử số (hoặc giá trị).');
        }
        if (($calculation === Calculation::Ratio) !== filled($denominator)) {
            throw new DomainException('Chỉ công thức tỷ lệ mới có mẫu số, và bắt buộc phải có.');
        }

        $this->forceFill([
            'calculation'            => $calculation,
            'multiplier'             => $multiplier,
            'numerator_definition'   => $numerator,
            'denominator_definition' => $denominator,
            'formula_approved_basis' => trim($basis),
            'formula_approved_by'    => $approver->id,
            'formula_approved_at'    => now(),
        ])->save();
    }

    /** Công thức hệ thống tự tính chỉ được coi là đã duyệt khi câu chữ được duyệt vẫn khớp công thức đang chạy. */
    public function isApproved(): bool
    {
        if ($this->formula_approved_basis === null || $this->formula_approved_by === null) {
            return false;
        }
        $formula = IndicatorFormulas::find($this->code);

        return $formula === null || ([$this->numerator_definition, $this->denominator_definition] === [$formula['numerator'], $formula['denominator']]
            && bccomp((string) $this->multiplier, (string) $formula['multiplier'], 4) === 0);
    }

    public function formulaApprover(): BelongsTo
    {
        return $this->belongsTo(User::class, 'formula_approved_by');
    }

    public function values(): HasMany
    {
        return $this->hasMany(IndicatorValue::class);
    }
}
