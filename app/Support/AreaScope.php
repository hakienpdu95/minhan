<?php

namespace App\Support;

use App\Enums\RoleEnum;
use App\Models\Consent;
use App\Models\User;
use App\Shared\Tenancy\Models\Organization;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Modules\GapAnalysis\Services\GapSummaryTable;

/**
 * Địa bàn của một tài khoản. Cán bộ xã chỉ thấy hồ sơ thuộc xã được gán, BQL KCN chỉ thấy nhu cầu của tổ chức
 * nằm trong KCN được gán; chưa được gán thì không thấy gì. Vai trò khác không bị giới hạn thêm.
 */
final class AreaScope
{
    /**
     * @param  list<string>|null  $wardCodes  null = không giới hạn theo xã
     * @param  list<string>|null  $zoneIds  null = không thẩm định theo KCN
     */
    private function __construct(
        private readonly User $user,
        public readonly ?array $wardCodes,
        private readonly ?array $zoneIds,
        private readonly bool $province,
    ) {}

    public static function for(User $user): self
    {
        return new self(
            $user,
            $user->hasRole(RoleEnum::WardOfficer->value) ? $user->wards()->pluck('wards.ward_code')->all() : null,
            $user->hasRole(RoleEnum::ZoneManager->value) ? $user->industrialZones()->pluck('industrial_zones.id')->all() : null,
            $user->hasAnyRole(['super-admin', RoleEnum::LaborDepartment->value]),
        );
    }

    /** Super-admin thao tác được trên dữ liệu của mọi tổ chức. */
    public static function allOrganizations(User $user): bool
    {
        return $user->hasRole('super-admin');
    }

    /** Bảng cung – cầu chưa tách theo xã, nên cán bộ xã không xem số của cả tổ chức. */
    public static function seesSupplyDemand(User $user): bool
    {
        return self::allOrganizations($user) || $user->checkPermissionTo('labor.statistics')
            || ($user->checkPermissionTo('labor.view') && ! $user->hasRole(RoleEnum::WardOfficer->value));
    }

    /** Số của mọi đơn vị: người có quyền thống kê và super-admin. */
    public static function seesSystemIndicators(User $user): bool
    {
        return self::allOrganizations($user) || $user->checkPermissionTo('labor.statistics');
    }

    /** Trang Chỉ số: số của mọi đơn vị, hoặc số của chính đơn vị mình với người quản lý phát triển nhân sự. */
    public static function seesIndicators(User $user): bool
    {
        return self::seesSystemIndicators($user) || (TenantContext::isSet() && GapSummaryTable::seesRealNumbers($user, TenantContext::getOrganizationId()));
    }

    /** Người thẩm định thấy nhu cầu của nhiều tổ chức, thay vì chỉ tổ chức của mình. */
    public function reviewsDemands(): bool
    {
        return $this->province || $this->zoneIds !== null;
    }

    public function limitDemands(Builder $query): Builder
    {
        return $this->province ? $query : $query->whereIn('recruitment_demands.organization_id',
            Organization::query()->whereIn('industrial_zone_id', $this->zoneIds ?? [])->select('id'));
    }

    public function limitLaborProfiles(Builder $query): Builder
    {
        return $this->wardCodes === null ? $query : $query->whereIn('labor_profiles.ward_code', $this->wardCodes);
    }

    /**
     * Phiếu đồng ý không ghi xã: cán bộ xã thấy phiếu do mình ghi và phiếu của người có hồ sơ trong xã.
     *
     * @param  Builder<Consent>  $query
     */
    public function limitConsents(Builder $query): Builder
    {
        return $this->wardCodes === null ? $query : $query->where(fn ($q) => $q->where('recorded_by', $this->user->id)
            ->orWhereHas('person.laborProfiles', fn ($p) => $p->whereIn('ward_code', $this->wardCodes)));
    }
}
