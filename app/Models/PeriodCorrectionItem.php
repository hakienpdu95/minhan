<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PeriodCorrectionItem extends Model
{
    use HasUuids;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['original_value' => 'decimal:4', 'corrected_value' => 'decimal:4'];
    }

    public function correction(): BelongsTo
    {
        return $this->belongsTo(PeriodCorrection::class, 'correction_id');
    }

    /** Khóa của ô số trong bản đóng băng. */
    public function cell(): string
    {
        return "{$this->dimension}|{$this->item_key}|{$this->metric}";
    }
}
