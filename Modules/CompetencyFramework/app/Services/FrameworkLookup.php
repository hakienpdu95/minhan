<?php

namespace Modules\CompetencyFramework\Services;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Modules\CompetencyFramework\Models\CompetencyFramework;
use Modules\CompetencyFramework\Models\FrameworkCompetency;

/**
 * Tra cứu nội dung khung. Chỉ đọc các bảng danh mục, không chạm tới người lao động, minh chứng hay kết quả đánh giá.
 */
final class FrameworkLookup
{
    public const PER_PAGE = 20;

    public const RULES = [
        'version'  => ['nullable', 'string', 'max:20'],
        'group'    => ['nullable', 'string', 'max:50'],
        'code'     => ['nullable', 'string', 'max:50'],
        'q'        => ['nullable', 'string', 'max:100'],
        'page'     => ['nullable', 'integer', 'min:1'],
        'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
    ];

    /**
     * Mỗi phần tử có cấu trúc của FrameworkContent::standard().
     *
     * @param  array{group?: ?string, code?: ?string, q?: ?string, per_page?: ?int}  $filters  code nhận mã bất biến hoặc mã tham chiếu của Bộ chuẩn, kỹ năng
     * @param  bool  $publicOnly  bỏ Bộ chuẩn riêng của một tổ chức
     */
    public static function standards(CompetencyFramework $framework, array $filters, bool $publicOnly = true): LengthAwarePaginator
    {
        [$group, $code] = [$filters['group'] ?? null, $filters['code'] ?? null];
        $term = isset($filters['q']) ? '%' . addcslashes($filters['q'], '%_\\') . '%' : null;

        return FrameworkCompetency::where('framework_version_id', $framework->id)
            ->whereHas('competencyVersion', fn (Builder $version) => $version
                ->when($publicOnly, fn ($q) => $q->whereHas('competency', fn ($c) => $c->whereNull('owner_org_id')))
                ->when($group, fn ($q) => $q->whereHas('competency.domain', fn ($d) => $d->where('code', $group)))
                ->when($code, fn ($q) => $q->where(fn ($any) => $any
                    ->whereHas('competency', fn ($c) => $c->where('open_code', $code)->orWhere('code', $code))
                    ->orWhereHas('skillVersions.skill', fn ($s) => $s->where('open_code', $code)->orWhere('ref_code', $code))))
                ->when($term, fn ($q) => $q->where(fn ($any) => $any->where('name', 'like', $term)->orWhere('definition', 'like', $term)
                    ->orWhereHas('competency', fn ($c) => $c->where('code', 'like', $term))
                    ->orWhereHas('skillVersions', fn ($s) => $s->where('name', 'like', $term)))))
            ->with(FrameworkContent::linkRelations())->orderBy('sort_order')->orderBy('id')
            ->paginate($filters['per_page'] ?? self::PER_PAGE)
            ->through(fn (FrameworkCompetency $link) => FrameworkContent::standard($link->competencyVersion));
    }
}
