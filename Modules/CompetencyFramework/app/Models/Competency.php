<?php

namespace Modules\CompetencyFramework\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\CompetencyFramework\Support\OpenCode;

/** Bộ chuẩn năng lực. open_code là mã bất biến; code (PT-1.01…) là mã tham chiếu để hiển thị. */
class Competency extends Model
{
    use HasUuids;
    use SoftDeletes;

    protected $fillable = [
        'domain_id',
        'owner_org_id',
        'open_code',
        'code',
        'name',
        'definition',
        'scope_and_exclusion',
    ];

    protected static function booted(): void
    {
        static::creating(fn (self $competency) => $competency->open_code ??= OpenCode::random(OpenCode::STANDARD));
    }

    public function domain(): BelongsTo
    {
        return $this->belongsTo(CompetencyDomain::class, 'domain_id');
    }

    public function skills(): HasMany
    {
        return $this->hasMany(Skill::class);
    }

    public function versions(): HasMany
    {
        return $this->hasMany(CompetencyVersion::class)->orderByDesc('version_number');
    }

    public function currentVersion(): ?CompetencyVersion
    {
        return $this->versions()->where('status', 'active')->first();
    }
}
