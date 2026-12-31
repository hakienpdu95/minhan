<?php

namespace Modules\Organization\Models;

use App\Enums\OrganizationType;
use App\Models\IndustrialZone;
use App\Models\IndustrySector;
use App\Models\Province;
use App\Models\User;
use App\Models\Ward;
use App\Shared\Tenancy\Models\Organization as BaseOrganization;
use App\Traits\HasTenantMedia;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\MediaLibrary\HasMedia;

class Organization extends BaseOrganization implements HasMedia
{
    use HasTenantMedia;

    protected $fillable = [
        'name',
        'slug',
        'status',
        'org_type',
        'parent_id',
        'owner_id',
        'tax_code',
        'phone',
        'email',
        'website',
        'industry',
        'industry_sector_id',
        'industrial_zone_id',
        'ownership_type_id',
        'description',
        'logo_path',
        'address',
        'city',
        'country',
        'postal_code',
        'province_code',
        'ward_code',
        'full_address',
    ];

    protected function casts(): array
    {
        return array_merge(parent::casts(), [
            'org_type' => OrganizationType::class,
        ]);
    }

    public function members(): HasMany
    {
        return $this->hasMany(OrganizationMember::class);
    }

    public function orgSettings(): HasMany
    {
        return $this->hasMany(OrganizationSetting::class);
    }

    public function memberUsers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'organization_members', 'organization_id', 'user_id')
            ->withPivot(['role', 'joined_at'])
            ->withTimestamps();
    }

    public function industrialZone(): BelongsTo
    {
        return $this->belongsTo(IndustrialZone::class);
    }

    public function industrySector(): BelongsTo
    {
        return $this->belongsTo(IndustrySector::class);
    }

    /** Tên ngành theo danh mục chuẩn; bản ghi cũ chưa gán mã thì dùng chữ tự do đã nhập. */
    public function industryLabel(): ?string
    {
        return $this->industrySector
            ? $this->industrySector->code . ' — ' . $this->industrySector->name
            : $this->industry;
    }

    public function province(): BelongsTo
    {
        return $this->belongsTo(Province::class, 'province_code', 'province_code');
    }

    public function ward(): BelongsTo
    {
        return $this->belongsTo(Ward::class, 'ward_code', 'ward_code');
    }

    public function getSetting(string $key, mixed $default = null): mixed
    {
        $setting = $this->orgSettings()->where('key', $key)->first();

        return $setting?->getCastedValue() ?? $default;
    }

    public function setSetting(string $key, mixed $value, string $type = 'string'): void
    {
        $serialized = match ($type) {
            'json'    => json_encode($value),
            'boolean' => $value ? '1' : '0',
            default   => (string) $value,
        };

        $this->orgSettings()->updateOrCreate(
            ['key' => $key],
            ['value' => $serialized, 'type' => $type]
        );
    }
}
