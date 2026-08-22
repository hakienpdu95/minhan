<?php

namespace Modules\Evidence\Models;

use App\Models\Person;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Evidence\Enums\ClarificationRequestStatus;
use Modules\Evidence\Enums\ClarificationRequestType;

class EvidenceClarificationRequest extends Model
{
    use HasUuids;
    use SoftDeletes;

    protected $fillable = [
        'evidence_id',
        'requester_id',
        'request_type',
        'title',
        'status',
        'due_date',
    ];

    protected function casts(): array
    {
        return [
            'request_type' => ClarificationRequestType::class,
            'status'       => ClarificationRequestStatus::class,
            'due_date'     => 'datetime',
        ];
    }

    public function evidence(): BelongsTo
    {
        return $this->belongsTo(Evidence::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(Person::class, 'requester_id');
    }

    public function replies(): HasMany
    {
        return $this->hasMany(EvidenceClarificationReply::class, 'request_id');
    }
}
