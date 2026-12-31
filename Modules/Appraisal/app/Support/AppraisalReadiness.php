<?php

namespace Modules\Appraisal\Support;

use App\Models\Membership;
use App\Support\TwinConsent;
use Illuminate\Database\Eloquent\Builder;
use Modules\CompetencyFramework\Enums\CompetencyFrameworkStatus;
use Modules\RoleProfile\Enums\RoleProfileStatus;

/** Trước khi lập đợt: đơn vị có bao nhiêu người đủ điều kiện phân công, còn lại vướng ở đâu. */
final class AppraisalReadiness
{
    /** @return array<string, array{people: int, without_profile: int, without_consent: int, ready: int}> theo mã đơn vị; null là mọi đơn vị */
    public static function byOrganization(?string $organizationId): array
    {
        $people  = self::count($organizationId);
        $profile = self::count($organizationId, self::withProfile(...));
        $ready   = self::count($organizationId, fn (Builder $q) => TwinConsent::limit(self::withProfile($q), 'memberships.person_id', 'memberships.organization_id'));

        return collect($people)->map(fn (int $total, string $id) => [
            'people'          => $total,
            'without_profile' => $total - ($profile[$id] ?? 0),
            'without_consent' => ($profile[$id] ?? 0) - ($ready[$id] ?? 0),
            'ready'           => $ready[$id] ?? 0,
        ])->all();
    }

    /** @return array<string, int> */
    private static function count(?string $organizationId, ?callable $limit = null): array
    {
        $query = Membership::query()->activeNow()->when($organizationId !== null, fn (Builder $q) => $q->where('memberships.organization_id', $organizationId));

        return ($limit ? $limit($query) : $query)->groupBy('memberships.organization_id')
            ->selectRaw('memberships.organization_id, COUNT(DISTINCT memberships.person_id) as total')->pluck('total', 'organization_id')->map(fn ($n) => (int) $n)->all();
    }

    /** Vị trí có hồ sơ đang hiệu lực, và hồ sơ đó có năng lực nằm trong một khung đang hiệu lực mà đơn vị dùng được. */
    private static function withProfile(Builder $query): Builder
    {
        return $query->whereExists(fn ($q) => $q->from('role_profiles')->whereColumn('role_profiles.job_position_id', 'memberships.position_id')
            ->whereColumn('role_profiles.organization_id', 'memberships.organization_id')->where('role_profiles.status', RoleProfileStatus::Active->value)->whereNull('role_profiles.deleted_at')
            ->whereExists(fn ($q) => $q->from('role_profile_competencies as rpc')
                ->join('competency_versions as cv', 'cv.competency_id', '=', 'rpc.competency_id')->whereNull('cv.deleted_at')->join('framework_competencies as fc', 'fc.competency_version_id', '=', 'cv.id')
                ->join('competency_frameworks as f', 'f.id', '=', 'fc.framework_version_id')->whereColumn('rpc.role_profile_id', 'role_profiles.id')
                ->where('f.status', CompetencyFrameworkStatus::Active->value)->whereNull('f.deleted_at')
                ->where(fn ($q) => $q->whereNull('f.organization_id')->orWhereColumn('f.organization_id', 'memberships.organization_id'))));
    }
}
