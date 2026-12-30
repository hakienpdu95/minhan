<?php

namespace Modules\RoleProfile\Support;

use Modules\CompetencyFramework\Models\CompetencyFramework;
use Modules\RoleProfile\Models\RoleProfile;
use Modules\RoleProfile\Models\RoleProfileCompetency;
use Modules\RoleProfile\Models\RoleProfileRequirement;
use Modules\RoleProfile\Models\RoleProfileTask;

/**
 * Nội dung một hồ sơ vị trí viết thành mảng đọc được mà không cần tra bảng khác. Dùng làm bản chụp lúc ban hành và để so sánh hai phiên bản.
 * Đổi cấu trúc thì tăng FORMAT và giữ cách đọc bản chụp cũ, vì bản chụp không sửa lại được.
 */
final class ProfileContent
{
    public const FORMAT = 1;

    /** Bản đã ban hành thì đọc bản chụp; chưa có bản chụp thì đọc dữ liệu hiện tại. */
    public static function of(RoleProfile $profile): array
    {
        return $profile->published_snapshot ?? self::live($profile);
    }

    public static function live(RoleProfile $profile): array
    {
        $profile->loadMissing(['organization', 'jobPosition' => fn ($q) => $q->withTrashed(), 'source', 'tasks', 'competencies.competency.domain', 'competencies.competency.versions.proficiencyLevels',
            'requirements.confirmer', ...array_map(fn ($name) => "requirements.{$name}", RoleProfileRequirement::CATALOGS)]);

        return [
            'format'               => self::FORMAT,
            'version_no'           => $profile->version_no,
            'source_version_no'    => $profile->source?->version_no,
            'change_reason'        => $profile->change_reason,
            'effective_from'       => $profile->effective_from?->toDateString(),
            'position'             => $profile->jobPosition->only(['id', 'code', 'name']),
            'organization'         => $profile->organization->only(['id', 'name']),
            'framework_code'       => $profile->framework_code,
            'frameworks'           => SelectableCompetencies::frameworks($profile)->map(fn (CompetencyFramework $item) => $item->only(['id', 'code', 'name', 'version']) + ['status' => $item->status->value])->values()->all(),
            'responsibility_scope' => $profile->responsibility_scope,
            'job_description'      => $profile->job_description ?? [],
            'source_reference'     => $profile->source_reference,
            'tasks'                => $profile->tasks->map(fn (RoleProfileTask $task) => $task->only(['id', 'order_column', 'name', 'description', 'expected_output', 'evaluation_criteria']))->values()->all(),
            'competencies'         => $profile->competencies->map(fn (RoleProfileCompetency $item) => [
                'id'           => $item->competency_id,
                'code'         => $item->competency?->code,
                'name'         => $item->competency?->name ?? $item->competency_label,
                'domain'       => $item->competency?->domain?->name,
                'version_id'   => $item->currentVersion()?->id,
                'definition'   => $item->currentVersion()?->definition,
                'min_level'    => $item->min_level,
                'target_level' => $item->target_level,
                'levels'       => $item->levelRange(),
                'own_levels'   => $item->ownLevelTexts(),
                'is_mandatory' => $item->is_mandatory,
            ])->values()->all(),
            'requirements'         => $profile->requirements->map(fn (RoleProfileRequirement $item) => ['id' => $item->id, 'type' => $item->type->value, 'level' => $item->level->value]
                + $item->only(array_diff(RoleProfileRequirement::CONTENT, ['type', 'level', 'education_level'])) + [
                    'education_level' => $item->education_level?->value,
                    'summary'         => $item->summary(),
                    'note'            => $item->note,
                    'confirmed_by'    => $item->confirmer?->name,
                    'confirmed_at'    => $item->confirmed_at?->toDateTimeString(),
                ])->values()->all(),
        ];
    }
}
