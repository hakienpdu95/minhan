<?php

namespace Modules\Person\Models;

use App\Foundation\Models\TenantAwareModel;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Person\Enums\PersonSource;
use Modules\Person\Enums\PersonStatus;

class Person extends TenantAwareModel
{
    /** Eloquent tự suy ra bảng "people" (plural irregular) — migration đặt tên "persons", phải khai rõ. */
    protected $table = 'persons';

    protected $fillable = [
        'uuid',
        'organization_id',
        'user_id',
        'legal_name',
        'display_name',
        'email',
        'phone',
        'national_id_hash',
        'date_of_birth',
        'gender',
        'status',
        'source',
        'duplicate_of_person_id',
        'created_by',
    ];

    protected $casts = [
        'status'        => PersonStatus::class,
        'source'        => PersonSource::class,
        'date_of_birth' => 'date',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $model): void {
            $model->uuid ??= (string) \Illuminate\Support\Str::uuid();
            $model->display_name ??= $model->legal_name;
        });
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    // ── Relationships ────────────────────────────────────────────────────────

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(Assignment::class);
    }

    public function primaryAssignment(): HasMany
    {
        return $this->assignments()->where('is_primary', true);
    }

    public function duplicateOf(): BelongsTo
    {
        return $this->belongsTo(self::class, 'duplicate_of_person_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    // ── Scopes ───────────────────────────────────────────────────────────────

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', PersonStatus::Active->value);
    }
}
