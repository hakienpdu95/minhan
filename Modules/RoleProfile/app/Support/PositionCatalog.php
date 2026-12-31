<?php

namespace Modules\RoleProfile\Support;

use App\Models\User;
use App\Support\AreaScope;
use Modules\RoleProfile\Enums\JobPositionStatus;
use Modules\RoleProfile\Models\JobCategory;
use Modules\RoleProfile\Models\JobPosition;
use Modules\RoleProfile\Models\RoleProfile;

/** Dữ liệu cho hai ô chọn dạng cây (resources/js/shared/tree-select.js): tên vị trí khi thêm vị trí, và vị trí việc làm khi tạo hồ sơ. */
final class PositionCatalog
{
    /**
     * Cây nghề: nhóm cấp 1-3 chỉ để mở; nghề cấp 4-5 và vị trí dùng chung đặt tên riêng thì chọn được.
     *
     * @param  list<string>  $sectors  môi trường của vị trí dùng chung được phép thấy
     * @return array{groups: list<array>, data: list<array>} theo thứ tự mã nghề; parent là id nút cha
     */
    public static function tree(array $sectors): array
    {
        $categories = JobCategory::orderBy('code')->get(['id', 'parent_id', 'level_depth', 'code', 'name'])->keyBy('id');
        $same       = fn (string $a, string $b) => mb_strtolower(trim($a)) === mb_strtolower(trim($b));
        $groups     = $data = [];

        foreach ($categories as $category) {
            $parent = $categories->get($category->parent_id);
            // Nghề cấp 5 trùng tên nghề cấp 4 chứa nó: chỉ hiện một dòng.
            if ($category->level_depth === 5 && $parent && $same($parent->name, $category->name)) {
                continue;
            }
            $node = ['id' => $category->id, 'parent' => $category->parent_id, 'group' => ! in_array($category->level_depth, JobCategory::ASSIGNABLE_LEVELS, true), 'code' => $category->code, 'name' => $category->name];
            $node['group'] ? $groups[] = $node : $data[] = $node + ['job_category_code' => $category->code];
        }

        $shared = JobPosition::whereNull('organization_id')->whereIn('sector_type', $sectors)->assignable()->orderBy('name')->get(['id', 'name', 'code', 'job_category_id']);
        foreach ($shared as $position) {
            $category = $categories->get($position->job_category_id);
            if ($category && $same($category->name, $position->name)) {
                continue; // chính là nghề đã có trong cây
            }
            $data[] = ['id' => $position->id, 'parent' => $category?->id, 'code' => $position->code, 'name' => $position->name, 'job_category_code' => $category?->code];
        }

        return ['groups' => $groups, 'data' => $data];
    }

    /**
     * Cây vị trí tạo hồ sơ được: vị trí riêng xếp theo tổ chức, vị trí dùng chung xếp theo nhóm nghề cấp 1-3.
     *
     * @return array{groups: list<array>, data: list<array>}
     */
    public static function positions(User $user): array
    {
        $all        = AreaScope::allOrganizations($user);
        $positions  = JobPosition::assignable()->where('status', JobPositionStatus::Active)
            ->when(! $all, fn ($q) => $q->where(fn ($q) => $q->whereNull('organization_id')->orWhere('organization_id', $user->organization_id)))
            ->with('organization:id,name')->orderBy('name')->get(['id', 'organization_id', 'job_category_id', 'code', 'name']);
        // Nội dung hồ sơ chỉ đưa ra phần người này được xem.
        $profiles   = RoleProfile::whereIn('job_position_id', $positions->modelKeys())->orderByDesc('version_no')
            ->get(['id', 'job_position_id', 'organization_id', 'version_no', 'status', 'created_at'])->groupBy('job_position_id');
        $categories = JobCategory::orderBy('code')->get(['id', 'parent_id', 'level_depth', 'code', 'name'])->keyBy('id');

        $owners = $positions->pluck('organization')->filter()->unique('id')->sortBy('name')
            ->map(fn ($owner) => ['id' => "org:{$owner->id}", 'parent' => null, 'group' => true, 'name' => "Riêng của {$owner->name}"]);
        $groups = $categories->whereNotIn('level_depth', JobCategory::ASSIGNABLE_LEVELS)
            ->map(fn ($category) => ['id' => $category->id, 'parent' => $category->parent_id, 'group' => true, 'name' => $category->name]);

        $data = $positions->map(function (JobPosition $position) use ($categories, $profiles, $all, $user) {
            $parent = $categories->get($position->job_category_id);
            while ($parent && in_array($parent->level_depth, JobCategory::ASSIGNABLE_LEVELS, true)) {
                $parent = $categories->get($parent->parent_id);
            }
            $own = $profiles->get($position->id, collect());

            return [
                'id'              => $position->id,
                'parent'          => $position->organization_id ? "org:{$position->organization_id}" : $parent?->id,
                'name'            => $position->name,
                'code'            => $position->code,
                'note'            => $position->organization_id && $own->isNotEmpty() ? 'Đã có hồ sơ' : null,
                'organization_id' => $position->organization_id,
                'profiles'        => $own->filter(fn ($profile) => $all || $profile->organization_id === $user->organization_id)
                    ->map(fn ($profile) => ['organization_id' => $profile->organization_id, 'version' => $profile->version, 'status' => mb_strtolower($profile->status->label()), 'url' => route('backend.role-profiles.edit', $profile)])->values(),
            ];
        });

        return ['groups' => [...$owners->values(), ...$groups->values()], 'data' => $data->all()];
    }
}
