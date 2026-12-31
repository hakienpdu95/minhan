<?php

namespace Modules\Evidence\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Evidence\Support\AllowedMimeTypes;

class EvidenceFile extends Model
{
    use HasUuids;
    use SoftDeletes;

    protected $fillable = [
        'evidence_id',
        'original_file_name',
        'storage_disk',
        'file_path',
        'mime_type',
        'file_size_bytes',
        'checksum',
    ];

    protected function casts(): array
    {
        return [
            'file_size_bytes' => 'integer',
        ];
    }

    public function evidence(): BelongsTo
    {
        return $this->belongsTo(Evidence::class);
    }

    public function scans(): HasMany
    {
        return $this->hasMany(EvidenceSecurityScan::class);
    }

    public function latestScan(): HasOne
    {
        return $this->hasOne(EvidenceSecurityScan::class)->latestOfMany();
    }

    public function isChecked(): bool
    {
        return $this->mime_type !== null;
    }

    public function isValid(): bool
    {
        return $this->isChecked() && AllowedMimeTypes::isAllowed($this->mime_type) && ($this->latestScan?->scan_result->allowsAccess() ?? false);
    }
}
