<?php

namespace Modules\Person\Models;

use App\Models\User;
use App\Shared\Tenancy\Traits\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Person\Enums\InvitationStatus;
use Spatie\Permission\Models\Role;

/** Không softDeletes — invitation không "xóa mềm", chỉ chuyển status revoked/expired (giữ lịch sử). */
class Invitation extends Model
{
    use BelongsToOrganization;

    protected $fillable = [
        'uuid',
        'organization_id',
        'person_id',
        'email',
        'token_hash',
        'proposed_role_id',
        'status',
        'expires_at',
        'used_at',
        'revoked_at',
        'invited_by',
    ];

    protected $casts = [
        'status'     => InvitationStatus::class,
        'expires_at' => 'datetime',
        'used_at'    => 'datetime',
        'revoked_at' => 'datetime',
    ];

    protected $hidden = ['token_hash'];

    protected static function booted(): void
    {
        static::creating(function (self $model): void {
            $model->uuid ??= (string) \Illuminate\Support\Str::uuid();
        });
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    // ── Relationships ────────────────────────────────────────────────────────

    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class);
    }

    public function proposedRole(): BelongsTo
    {
        return $this->belongsTo(Role::class, 'proposed_role_id');
    }

    public function invitedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'invited_by');
    }

    // ── Helpers ──────────────────────────────────────────────────────────────

    public function isExpired(): bool
    {
        return $this->status === InvitationStatus::Pending && $this->expires_at->isPast();
    }
}
