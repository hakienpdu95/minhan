<?php

namespace App\Models;

use App\Enums\AccountLifecycleStatus;
use App\Models\NotificationPreference;
use App\Models\PushSubscription;
use App\Shared\Tenancy\Models\Organization;
use App\Shared\Tenancy\TenantContext;
use App\Support\DemoData;
use App\Support\EmailMask;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Modules\Auth\Models\SocialAccount;
use Modules\Organization\Models\OrganizationMember;
use Spatie\Activitylog\Models\Activity;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;
use Spatie\Permission\Traits\HasRoles;

#[Fillable([
    'name', 'email', 'password',
    'organization_id', 'last_active_at',
    'status', 'trust_level',
    'email_verified_at',
])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, HasRoles, LogsActivity, HasUuids;

    protected function casts(): array
    {
        return [
            'email_verified_at'  => 'datetime',
            'last_active_at'     => 'datetime',
            'password'           => 'hashed',
            'status'             => AccountLifecycleStatus::class,
            'trust_level'        => 'integer',
        ];
    }

    // ── Relationships ────────────────────────────────────────────────

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function organizationMembership(): HasOne
    {
        return $this->hasOne(OrganizationMember::class);
    }

    public function organizationMemberships(): HasMany
    {
        return $this->hasMany(OrganizationMember::class);
    }

    public function person(): HasOne
    {
        return $this->hasOne(Person::class);
    }

    /** Xã phụ trách, dùng cho vai trò cán bộ xã. */
    public function wards(): BelongsToMany
    {
        return $this->belongsToMany(Ward::class, 'user_wards', 'user_id', 'ward_code', 'id', 'ward_code')
            ->using(UuidPivot::class)->withTimestamps();
    }

    /** Khu công nghiệp phụ trách, dùng cho vai trò ban quản lý. */
    public function industrialZones(): BelongsToMany
    {
        return $this->belongsToMany(IndustrialZone::class, 'user_industrial_zones')->using(UuidPivot::class)->withTimestamps();
    }

    public function pushSubscriptions(): HasMany
    {
        return $this->hasMany(PushSubscription::class);
    }

    public function notificationPreferences(): HasMany
    {
        return $this->hasMany(NotificationPreference::class);
    }

    public function socialAccounts(): HasMany
    {
        return $this->hasMany(SocialAccount::class);
    }

    // ── Identity helpers ─────────────────────────────────────────────

    public function isFree(): bool
    {
        return $this->organization_id === null;
    }

    public function isOrgMember(): bool
    {
        return $this->organization_id !== null;
    }

    /** Mọi đường đăng nhập và mọi yêu cầu sau đó đều hỏi ở đây. */
    public function canLogin(): bool
    {
        return $this->status->canLogin() && ! DemoData::blocksLogin($this);
    }

    public function isSuspended(): bool
    {
        return $this->status === AccountLifecycleStatus::Suspended;
    }

    // ── Tenant Helpers ───────────────────────────────────────────────

    public function getCurrentOrganizationIdAttribute(): ?string
    {
        if (TenantContext::isSet()) {
            return TenantContext::getOrganizationId();
        }

        if (config('tenancy.resolve_via_memberships')) {
            return $this->person?->activeMembership()?->organization_id ?? $this->organization_id;
        }

        return $this->organization_id;
    }

    public function getCurrentOrganizationAttribute(): ?Organization
    {
        return TenantContext::get() ?? $this->organization;
    }

    public function belongsToOrganization(string $organizationId): bool
    {
        return $this->organization_id === $organizationId;
    }

    /**
     * Vai trò của tài khoản gán theo đơn vị của tài khoản, nên quyền quản lý chỉ có tác dụng với dữ liệu của đúng đơn vị đó,
     * dù người này đang là thành viên đơn vị khác hay gửi X-Organization-ID. Việc liên đơn vị là của super-admin (Gate::before).
     */
    public function managesOrganization(?string $organizationId): bool
    {
        return $organizationId !== null && $organizationId === $this->organization_id;
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['name', 'email', 'status'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges()
            ->setDescriptionForEvent(fn (string $event) => match ($event) {
                'created' => "Tạo tài khoản: " . EmailMask::of($this->email),
                'updated' => "Cập nhật tài khoản: " . EmailMask::of($this->email),
                'deleted' => "Xóa tài khoản: " . EmailMask::of($this->email),
                default   => $event,
            })
            ->useLogName('Auth');
    }

    /** Thư viện nhật ký gọi hàm này ngay trước khi lưu. */
    public function beforeActivityLogged(Activity $activity, string $event): void
    {
        $changes = $activity->attribute_changes?->toArray() ?? [];
        foreach ($changes as $side => $values) {
            isset($values['email']) && $changes[$side]['email'] = EmailMask::of($values['email']);
        }
        $activity->attribute_changes = collect($changes);
    }
}
