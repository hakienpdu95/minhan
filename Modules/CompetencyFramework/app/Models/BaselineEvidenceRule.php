<?php

namespace Modules\CompetencyFramework\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Evidence\Enums\EvidenceCategory;
use Modules\RoleProfile\Enums\JobPositionSectorType;

class BaselineEvidenceRule extends Model
{
    use HasUuids;
    use SoftDeletes;

    protected $fillable = [
        'criterion_id',
        'evidence_type',
        'sector_type',
        'description',
        'valid_months',
    ];

    protected function casts(): array
    {
        return ['evidence_type' => EvidenceCategory::class, 'sector_type' => JobPositionSectorType::class, 'valid_months' => 'integer'];
    }

    public function validityLabel(): string
    {
        return $this->valid_months ? "dùng trong {$this->valid_months} tháng" : 'theo hạn ghi trên giấy';
    }

    public function criterion(): BelongsTo
    {
        return $this->belongsTo(Criterion::class, 'criterion_id');
    }
}
