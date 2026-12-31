<?php

namespace Modules\Evidence\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Appraisal\Models\AppraisalResultEvidence;
use Modules\CompetencyFramework\Models\Criterion;
use Modules\Evidence\Enums\EvidenceCriterionMappingSource;
use Modules\Evidence\Enums\EvidenceCriterionMappingStatus;

class EvidenceCriterionMapping extends Model
{
    use HasUuids;

    protected $fillable = [
        'evidence_id',
        'criterion_id',
        'mapping_source',
        'relevance_score',
        'confidence_score',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'mapping_source'   => EvidenceCriterionMappingSource::class,
            'status'           => EvidenceCriterionMappingStatus::class,
            'relevance_score'  => 'decimal:2',
            'confidence_score' => 'decimal:2',
        ];
    }

    public function evidence(): BelongsTo
    {
        return $this->belongsTo(Evidence::class);
    }

    public function criterion(): BelongsTo
    {
        return $this->belongsTo(Criterion::class);
    }

    /** Các chỗ trong phiếu đánh giá viện dẫn ánh xạ này, kể cả phiếu đã hủy: bản chụp cũ vẫn dựa vào đó. */
    public function citations(): HasMany
    {
        return $this->hasMany(AppraisalResultEvidence::class, 'mapping_id');
    }
}
