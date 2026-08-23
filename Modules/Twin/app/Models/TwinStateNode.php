<?php

namespace Modules\Twin\Models;

use App\Models\Person;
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
