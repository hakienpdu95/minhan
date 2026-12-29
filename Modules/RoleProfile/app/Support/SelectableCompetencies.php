<?php

namespace Modules\RoleProfile\Support;

use Illuminate\Database\Eloquent\Builder;
use Modules\CompetencyFramework\Enums\CompetencyFrameworkStatus;
use Modules\CompetencyFramework\Models\Competency;

/** Bộ chuẩn chọn được cho hồ sơ vị trí: nằm trong khung nháp hoặc đang hiệu lực, thuộc danh mục chung hoặc của chính tổ chức. */
final class SelectableCompetencies
{
    public static function for(?string $organizationId): Builder
    {
        return Competency::query()
            ->where(fn ($q) => $q->whereNull('owner_org_id')->when($organizationId, fn ($o) => $o->orWhere('owner_org_id', $organizationId)))
            ->whereHas('versions.frameworkCompetencies.framework', fn ($q) => $q->whereIn('status', [CompetencyFrameworkStatus::Draft, CompetencyFrameworkStatus::Active]));
    }
}
