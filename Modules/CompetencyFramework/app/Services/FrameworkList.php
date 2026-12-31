<?php

namespace Modules\CompetencyFramework\Services;

use App\Models\User;
use App\Support\AreaScope;
use Illuminate\Support\Collection;
use Modules\CompetencyFramework\Enums\CompetencyFrameworkStatus as Status;
use Modules\CompetencyFramework\Models\CompetencyFramework;

/** Dữ liệu bảng danh sách khung: mỗi dòng cho biết khung đang ở đâu, còn thiếu gì và người xem bấm gì tiếp. */
final class FrameworkList
{
    /**
     * @param  Collection<string, int>  $profiles  id khung => số hồ sơ vị trí đang dùng
     * @return Collection<int, array> khung cần xử lý đứng trước
     */
    public static function rows(User $user, Collection $profiles): Collection
    {
        return CompetencyFramework::with('organization')->unless(AreaScope::allOrganizations($user), fn ($q) => $q->usableBy($user->organization_id))->withCount('frameworkCompetencies')->orderBy('name')->latest()->get()
            ->map(fn (CompetencyFramework $framework) => self::row($framework, $user, (int) $profiles->get($framework->id, 0)))->sortBy('rank')->values();
    }

    private static function row(CompetencyFramework $framework, User $user, int $profiles): array
    {
        $status  = $framework->status;
        $canEdit = $status === Status::Draft && $user->can('update', $framework);
        $missing = $canEdit ? $framework->missingForReview() : [];
        $early   = $framework->effective_from?->isAfter(today());
        $approve = $status === Status::InReview && $framework->submitted_by !== $user->id && ! $early && $user->can('approve', $framework);
        $from    = $framework->effective_from?->format('d/m/Y');

        return [
            'name'      => $framework->name,
            'code'      => $framework->code,
            'version'   => $framework->version,
            'owner'     => $framework->organization?->name ?? 'Dùng chung',
            'status'    => $status->value,
            'label'     => $status->label(),
            'badge'     => $status->badgeClass(),
            'rank'      => $approve ? 0 : array_search($status, [1 => Status::Draft, Status::InReview, Status::Active, Status::Retired], true),
            'standards' => $framework->framework_competencies_count,
            'profiles'  => $profiles,
            'returned'  => $canEdit && $framework->returned_reason ? "Bị trả lại: {$framework->returned_reason}" : null,
            'missing'   => $missing !== [],
            'note'      => match (true) {
                $approve                     => 'Đang chờ bạn duyệt.',
                $status === Status::InReview => $early ? "Có hiệu lực từ {$from}, đến ngày đó mới duyệt được." : 'Đang chờ người khác duyệt.',
                $canEdit                     => $missing ? implode(' ', $missing) : 'Đã đủ nội dung, có thể gửi duyệt.',
                $status === Status::Active   => $from ? "Có hiệu lực từ {$from}." : '',
                $status === Status::Retired  => $framework->effective_to ? "Hết hiệu lực từ {$framework->effective_to->format('d/m/Y')}." : '',
                default                      => '',
            },
            'action'    => $approve ? 'Xem và duyệt' : ($canEdit ? 'Làm tiếp' : 'Xem'),
            'primary'   => $approve,
            'url'       => route('backend.competency-frameworks.edit', $framework),
            'delete'    => $status->isEditable() && $user->can('delete', $framework) ? route('backend.competency-frameworks.destroy', $framework) : null,
        ];
    }
}
