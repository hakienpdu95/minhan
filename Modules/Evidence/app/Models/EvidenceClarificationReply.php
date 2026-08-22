<?php

namespace Modules\Evidence\Models;

use App\Models\Person;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EvidenceClarificationReply extends Model
{
    use HasUuids;

    protected $fillable = [
        'request_id',
        'sender_id',
        'content',
        'attached_evidence_file_id',
        'sent_at',
    ];

    protected function casts(): array
    {
        return [
            'sent_at' => 'datetime',
        ];
    }

    public function request(): BelongsTo
    {
        return $this->belongsTo(EvidenceClarificationRequest::class, 'request_id');
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(Person::class, 'sender_id');
    }

    public function attachedFile(): BelongsTo
    {
        return $this->belongsTo(EvidenceFile::class, 'attached_evidence_file_id');
    }
}
