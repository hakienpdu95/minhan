<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Sổ cái gộp hồ sơ người. Chỉ PersonMerger được ghi; không xóa dòng nào. */
class PersonMerge extends Model
{
    use HasUuids;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['merged_at' => 'datetime', 'unmerged_at' => 'datetime', 'moved_refs' => 'array', 'duplicate_periods' => 'array'];
    }

    /** Một người bị đếm hai lần trong kỳ đã chốt này mà chưa bản đính chính nào nhận xử lý. */
    public function scopeAwaitingCorrection(Builder $query, string $periodId): Builder
    {
        return $query->whereNull('unmerged_at')->whereJsonContains('duplicate_periods', $periodId)
            ->whereNotExists(fn ($q) => $q->from('period_corrections as c')->where('c.period_id', $periodId)
                ->whereRaw("JSON_CONTAINS(COALESCE(c.merge_ids, '[]'), JSON_QUOTE(person_merges.id))"));
    }

    public function source(): BelongsTo
    {
        return $this->belongsTo(Person::class, 'source_person_id');
    }

    public function target(): BelongsTo
    {
        return $this->belongsTo(Person::class, 'target_person_id');
    }
}
