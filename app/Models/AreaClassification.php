<?php

namespace App\Models;

use App\Enums\AreaClassificationType;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AreaClassification extends Model
{
    use HasUuids;

    protected $fillable = ['ward_code', 'type', 'value', 'legal_basis', 'effective_from', 'effective_to'];

    protected function casts(): array
    {
        return [
            'type'           => AreaClassificationType::class,
            'effective_from' => 'date:Y-m-d',
            'effective_to'   => 'date:Y-m-d',
        ];
    }

    public function ward(): BelongsTo
    {
        return $this->belongsTo(Ward::class, 'ward_code', 'ward_code');
    }

    /** Phân loại có hiệu lực tại một ngày — số liệu của kỳ nào phải dùng phân loại của kỳ đó. */
    public function scopeEffectiveOn(Builder $query, CarbonInterface $date): Builder
    {
        return $query->whereDate('effective_from', '<=', $date)
            ->where(fn ($q) => $q->whereNull('effective_to')->orWhereDate('effective_to', '>=', $date));
    }
}
