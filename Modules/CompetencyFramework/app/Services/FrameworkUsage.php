<?php

namespace Modules\CompetencyFramework\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\CompetencyFramework\Enums\ProficiencyScale;
use Modules\CompetencyFramework\Models\CompetencyFramework;

/** Hồ sơ vị trí nào đang cần từng Bộ chuẩn của khung, và cần mức nào. Chỉ dùng ở trang quản lý, không đưa ra trang tra cứu công khai. */
final class FrameworkUsage
{
    /** @param Collection<string, Collection<string, Collection>> $byStandard mã bất biến => mức cần đạt => các hồ sơ (id, name) */
    private function __construct(public readonly Collection $byStandard, public readonly int $profiles) {}

    /** @param ?string $organizationId chỉ tính hồ sơ của tổ chức này; null = mọi tổ chức, chuỗi rỗng = không tổ chức nào. Bỏ qua hồ sơ đã thu hồi. */
    public static function of(CompetencyFramework $framework, ?string $organizationId = null): self
    {
        $rows = DB::table('role_profile_competencies as r')
            ->join('role_profiles as p', 'p.id', '=', 'r.role_profile_id')->join('job_positions as j', 'j.id', '=', 'p.job_position_id')->join('competencies as c', 'c.id', '=', 'r.competency_id')
            ->whereNull('p.deleted_at')->where('p.status', '!=', 'retired')->when($organizationId !== null, fn ($q) => $q->where('p.organization_id', $organizationId))
            ->whereIn('c.id', $framework->competencyVersions()->select('competency_id'))
            ->orderByDesc('r.target_level')->orderByDesc('r.min_level')->orderBy('j.name')
            ->get(['c.open_code', 'r.min_level', 'r.target_level', 'p.id', 'j.name']);

        return new self(
            $rows->groupBy('open_code')->map(fn ($items) => $items->groupBy(fn ($row) => ProficiencyScale::range("{$row->min_level} đến {$row->target_level}"))),
            $rows->unique('id')->count(),
        );
    }

    /** @return Collection<string, int> id khung => số hồ sơ vị trí đang dùng, cùng cách tính với of() */
    public static function profileCounts(?string $organizationId = null): Collection
    {
        return DB::table('framework_competencies as f')
            ->join('competency_versions as v', 'v.id', '=', 'f.competency_version_id')->join('role_profile_competencies as r', 'r.competency_id', '=', 'v.competency_id')
            ->join('role_profiles as p', 'p.id', '=', 'r.role_profile_id')
            ->whereNull('p.deleted_at')->where('p.status', '!=', 'retired')->when($organizationId !== null, fn ($q) => $q->where('p.organization_id', $organizationId))
            ->groupBy('f.framework_version_id')->selectRaw('f.framework_version_id as id, count(distinct p.id) as total')->pluck('total', 'id');
    }

    /** Số hồ sơ vị trí cần Bộ chuẩn này. */
    public function count(string $openCode): int
    {
        return $this->byStandard->get($openCode, collect())->flatten(1)->unique('id')->count();
    }

    /** @return list<string> ví dụ "4 hồ sơ cần Thành thạo đến Chuyên gia" */
    public function lines(string $openCode): array
    {
        return $this->byStandard->get($openCode, collect())->map(fn ($items, $range) => "{$items->count()} hồ sơ cần {$range}")->values()->all();
    }
}
