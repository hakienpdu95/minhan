<?php

namespace App\Services;

use App\Enums\QualificationLevel;
use App\Shared\Tenancy\Models\Organization;
use Illuminate\Support\Collection;
use Modules\CompetencyFramework\Models\Competency;
use Modules\RoleProfile\Enums\JobPositionStatus;
use Modules\RoleProfile\Enums\RoleProfileStatus;
use Modules\RoleProfile\Models\JobCategory;
use Modules\RoleProfile\Models\RoleProfile;

/** Yêu cầu của một nghề, lấy từ danh mục nghề (cấp kỹ năng QĐ 34/2020) và hồ sơ vị trí đang hiệu lực. Chỉ để gợi ý khi nhập nhu cầu. */
class JobRequirementHints
{
    /** @return array{qualification: ?string, competencies: list<array{id: string, min_level: ?int}>, tasks: list<string>} */
    public function for(JobCategory $job, string $organizationId): array
    {
        $profile = $this->roleProfile($job, $organizationId)?->load(['competencies', 'tasks']);

        return [
            'qualification' => QualificationLevel::minimumForJob($job)?->value,
            'competencies'  => $profile?->competencies->whereIn('competency_id', $this->competencies($organizationId)->modelKeys())
                ->map(fn ($c) => ['id' => $c->competency_id, 'min_level' => $c->min_level])->values()->all() ?? [],
            'tasks'         => $profile?->tasks->pluck('name')->take(6)->values()->all() ?? [],
        ];
    }

    /** Năng lực đang hiệu lực, thuộc danh mục chung hoặc của chính tổ chức. */
    public function competencies(string $organizationId): Collection
    {
        return Competency::with('domain:id,name')
            ->where(fn ($q) => $q->whereNull('owner_org_id')->orWhere('owner_org_id', $organizationId))
            ->whereHas('versions', fn ($q) => $q->where('status', 'active'))->orderBy('code')->get();
    }

    /** Ưu tiên hồ sơ của chính tổ chức, rồi hồ sơ mẫu chung; nghề cấp 5 chưa có hồ sơ thì dùng nghề cấp 4 chứa nó. */
    private function roleProfile(JobCategory $job, string $organizationId): ?RoleProfile
    {
        $template = Organization::where('is_system', true)->pluck('id');

        foreach (array_filter([$job->id, $job->level_depth === 5 ? $job->parent_id : null]) as $jobId) {
            $found = RoleProfile::with('jobPosition:id,job_category_id')->where('status', RoleProfileStatus::Active)
                ->whereIn('organization_id', [$organizationId, ...$template])
                ->whereHas('jobPosition', fn ($q) => $q->where('job_category_id', $jobId)->where('status', JobPositionStatus::Active)
                    ->where(fn ($o) => $o->whereNull('organization_id')->orWhere('organization_id', $organizationId)))
                ->orderByRaw('organization_id = ? DESC', [$organizationId])->latest('created_at')->latest('id')->first();

            if ($found) {
                return $found;
            }
        }

        return null;
    }
}
