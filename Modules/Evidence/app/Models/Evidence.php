<?php

namespace Modules\Evidence\Models;

use App\Models\Person;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Evidence\Enums\EvidenceCategory;
use Modules\Evidence\Enums\EvidenceIntakeStatus;
use Modules\Evidence\Enums\EvidenceVerificationStatus;
use Modules\Evidence\Observers\EvidenceObserver;

#[ObservedBy(EvidenceObserver::class)]
class Evidence extends Model
{
    use HasUuids;
    use SoftDeletes;

    protected $table = 'evidences';

    protected $fillable = [
        'person_id',
        'evidence_source_id',
        'title',
        'evidence_category',
        'intake_status',
        'received_at',
        'effective_from',
        'effective_to',
        'resubmitted_from_evidence_id',
    ];

    protected function casts(): array
    {
        return [
            'intake_status'     => EvidenceIntakeStatus::class,
            'evidence_category' => EvidenceCategory::class,
            'received_at'    => 'datetime',
            'effective_from' => 'datetime',
            'effective_to'   => 'datetime',
        ];
    }

    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class);
    }

    public function source(): BelongsTo
    {
        return $this->belongsTo(EvidenceSource::class, 'evidence_source_id');
    }

    public function files(): HasMany
    {
        return $this->hasMany(EvidenceFile::class);
    }

    public function verification(): HasOne
    {
        return $this->hasOne(EvidenceVerification::class);
    }

    /** Đã xác minh và chưa bị thu hồi hay hết hạn, nên được dùng làm căn cứ chấm điểm. */
    public function isUsableForScoring(): bool
    {
        return in_array($this->verification?->verification_status, [EvidenceVerificationStatus::Verified, EvidenceVerificationStatus::PartiallyVerified], true);
    }

    public function stateTransitions(): HasMany
    {
        return $this->hasMany(EvidenceStateTransition::class);
    }

    public function clarificationRequests(): HasMany
    {
        return $this->hasMany(EvidenceClarificationRequest::class);
    }

    public function criterionMappings(): HasMany
    {
        return $this->hasMany(EvidenceCriterionMapping::class);
    }

    public function resubmittedFrom(): BelongsTo
    {
        return $this->belongsTo(self::class, 'resubmitted_from_evidence_id');
    }

    public function resubmissions(): HasMany
    {
        return $this->hasMany(self::class, 'resubmitted_from_evidence_id');
    }
}
