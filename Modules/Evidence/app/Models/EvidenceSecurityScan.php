<?php

namespace Modules\Evidence\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Evidence\Enums\EvidenceScanResult;

class EvidenceSecurityScan extends Model
{
    use HasUuids;

    protected $fillable = [
        'evidence_file_id',
        'scan_provider',
        'scan_result',
        'threat_signature',
        'scanned_at',
    ];

    protected function casts(): array
    {
        return [
            'scan_result' => EvidenceScanResult::class,
            'scanned_at'  => 'datetime',
        ];
    }

    public function file(): BelongsTo
    {
        return $this->belongsTo(EvidenceFile::class, 'evidence_file_id');
    }
}
