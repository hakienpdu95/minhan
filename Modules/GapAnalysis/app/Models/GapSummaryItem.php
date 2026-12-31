<?php

namespace Modules\GapAnalysis\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\GapAnalysis\Enums\GapCategory;

/** Số người của một năng lực bắt buộc, chia vào năm cột không giao nhau. */
class GapSummaryItem extends Model
{
    use HasUuids;

    /** Loại khoảng cách của từng người => cột. */
    public const COLUMNS = [
        GapCategory::Met->value                => 'meets_target',
        GapCategory::NeedsReinforcement->value => 'at_min_below_target',
        GapCategory::Unmet->value              => 'below_min',
        GapCategory::InsufficientData->value   => 'insufficient_data',
        GapCategory::Expired->value            => 'needs_reverification',
    ];

    public const LABELS = ['meets_target' => 'Đạt mục tiêu', 'at_min_below_target' => 'Đạt tối thiểu, dưới mục tiêu', 'below_min' => 'Dưới tối thiểu', 'insufficient_data' => 'Chưa đủ dữ liệu', 'needs_reverification' => 'Cần xác minh lại'];

    protected $fillable = ['gap_summary_id', 'competency_id', 'competency_label', 'min_level', 'target_level', 'people_count', ...self::COLUMNS];

    protected function casts(): array
    {
        return array_fill_keys(['min_level', 'target_level', 'people_count', ...array_values(self::COLUMNS)], 'integer');
    }

    /** Số người cần đào tạo: chưa đạt mục tiêu và đã biết đang ở cấp nào. */
    public function needsTraining(): int
    {
        return $this->at_min_below_target + $this->below_min;
    }

    public function levels(): HasMany
    {
        return $this->hasMany(GapSummaryItemLevel::class)->orderBy('level_value');
    }

    /** @return array<int, int> cấp => số người */
    public function levelCounts(): array
    {
        return $this->levels->mapWithKeys(fn ($row) => [$row->level_value => $row->people_count])->all();
    }
}
