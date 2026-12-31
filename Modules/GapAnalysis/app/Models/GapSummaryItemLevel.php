<?php

namespace Modules\GapAnalysis\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Số người đang ở một cấp (0 là chưa đạt L1). Không gồm người chưa đủ dữ liệu hoặc cần xác minh lại. */
class GapSummaryItemLevel extends Model
{
    use HasUuids;

    protected $fillable = ['gap_summary_item_id', 'level_value', 'people_count'];

    protected function casts(): array
    {
        return ['level_value' => 'integer', 'people_count' => 'integer'];
    }
}
