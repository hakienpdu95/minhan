<?php

namespace Modules\Evidence\Models;

use App\Models\Person;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Evidence\Enums\EvidenceVerificationMethod;
use Modules\Evidence\Enums\EvidenceVerificationStatus;

class EvidenceVerification extends Model
{
    use HasUuids;
    use SoftDeletes;

    protected $fillable = [
        'evidence_id',
        'verifier_person_id',
        'verification_method',
        'verification_status',
        'verified_at',
        'expiry_date',
        'internal_notes',
    ];

    protected function casts(): array
    {
        return [
            'verification_method' => EvidenceVerificationMethod::class,
            'verification_status' => EvidenceVerificationStatus::class,
            'verified_at'          => 'datetime',
            'expiry_date'          => 'date:Y-m-d',
        ];
    }

    public function evidence(): BelongsTo
    {
        return $this->belongsTo(Evidence::class);
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(Person::class, 'verifier_person_id');
    }
}
