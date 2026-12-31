<?php

namespace Modules\Twin\Models;

use App\Models\Person;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\CompetencyFramework\Models\Competency;
use Modules\Twin\Enums\TwinStateNodeStatus;

class TwinStateNode extends Model
{
    use HasUuids;
    use SoftDeletes;

    protected $fillable = [
        'person_id',
        'competency_id',
        'current_snapshot_id',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'status' => TwinStateNodeStatus::class,
        ];
    }

    /**
     * Khi hai dòng đã gộp của một người cùng có Bản sao số ở một bộ chuẩn thì chuỗi của dòng chính là chính thức; chuỗi kia chỉ còn ở
     * trang lịch sử, không trộn điểm.
     */
    public function scopeOfficial(Builder $query): Builder
    {
        return $query->whereNotExists(fn ($q) => $q->from('persons as me')->join('persons as twin', fn ($j) => $j
            ->on('twin.id', '=', 'me.merged_into_person_id')->orOn(fn ($o) => $o->on('twin.merged_into_person_id', '=', 'me.merged_into_person_id')->on('twin.id', '<', 'me.id')))
            ->join('twin_state_nodes as other', 'other.person_id', '=', 'twin.id')->whereNull('other.deleted_at')
            ->whereColumn('me.id', 'twin_state_nodes.person_id')->whereNotNull('me.merged_into_person_id')->whereColumn('other.competency_id', 'twin_state_nodes.competency_id'));
    }

    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class);
    }

    public function competency(): BelongsTo
    {
        return $this->belongsTo(Competency::class);
    }

    public function currentSnapshot(): BelongsTo
    {
        return $this->belongsTo(TwinSnapshot::class, 'current_snapshot_id');
    }

    public function snapshots(): HasMany
    {
        return $this->hasMany(TwinSnapshot::class, 'state_node_id');
    }
}
