<?php

namespace Modules\GapAnalysis\Services;

use App\Enums\PermissionEnum as P;
use App\Models\User;
use App\Support\SmallCellGuard;
use DomainException;
use Modules\GapAnalysis\Models\GapSummary;
use Modules\GapAnalysis\Models\GapSummaryItem;

/**
 * Nơi duy nhất đưa số của bản tổng hợp ra trang hoặc JSON. Người quản lý phát triển nhân sự của chính đơn vị đó nhận số thật; mọi người khác,
 * kể cả super-admin, nhận bản đã ẩn: ô bị ẩn là null ngay từ đây, không phải số thật rồi che bằng giao diện.
 */
class GapSummaryTable
{
    /** @return array{masked: bool, people: ?int, rows: list<array<string, mixed>>} */
    public function for(GapSummary $summary, User $user): array
    {
        return self::seesRealNumbers($user, $summary->organization_id) ? $this->real($summary) : $this->published($summary);
    }

    public static function seesRealNumbers(User $user, string $organizationId): bool
    {
        return $user->managesOrganization($organizationId) && $user->can(P::GAP_DEV_MANAGE->value);
    }

    private function real(GapSummary $summary): array
    {
        return ['masked' => false, 'people' => $summary->people_count, 'rows' => $summary->items()->with('levels')->get()->map(fn (GapSummaryItem $item) => $this->row($item, $item->only(array_values(GapSummaryItem::COLUMNS)), $item->levelCounts()))->all()];
    }

    /**
     * Bản có thể công bố. Tính lần lượt từ bản chốt đầu tiên, vì một ô chỉ thay đổi 1–4 người so với số đã công bố gần nhất cũng phải ẩn:
     * lấy hai bản trừ nhau là ra nhóm ít người.
     */
    public function published(GapSummary $summary): array
    {
        $summary->isFinalized() || throw new DomainException('Bản tổng hợp chưa chốt nên chưa có bản công bố.');
        $min  = (int) config('reporting.min_cell_size');
        $last = [];
        foreach (GapSummary::chain($summary->organization_id, $summary->job_position_id)->where('status', GapSummary::FINALIZED)->where('version_no', '<=', $summary->version_no)->orderBy('version_no')->with('items.levels')->get() as $version) {
            $table = $this->mask($version, $last, $min);
        }

        return $table;
    }

    /** @param array<string, int> $last số đã công bố gần nhất của từng ô, cập nhật sau mỗi bản */
    private function mask(GapSummary $summary, array &$last, int $min): array
    {
        if ($summary->people_count < $min) {
            $blank = fn (array $cells) => array_fill_keys(array_keys($cells), null);

            return ['masked' => true, 'people' => null, 'rows' => $summary->items->map(fn (GapSummaryItem $item) => $this->row($item, $blank(array_flip(GapSummaryItem::COLUMNS)), $blank($item->levelCounts())))->all()];
        }
        $shown     = [];
        $changed   = fn (string $cell, int $value) => isset($last[$cell]) && abs($value - $last[$cell]) > 0 && abs($value - $last[$cell]) < $min;
        $moved     = fn (string $prefix, array $cells) => array_keys(array_filter($cells, fn ($value, $key) => $changed("{$prefix}|{$key}", $value), ARRAY_FILTER_USE_BOTH));
        $people    = $changed('people', $summary->people_count) ? null : $summary->people_count;
        $rows      = [];
        foreach ($summary->items as $item) {
            $counts  = $item->only(array_values(GapSummaryItem::COLUMNS));
            $forced  = $moved($item->competency_id, $counts);
            $columns = SmallCellGuard::protect($counts, $min, $forced);
            if ($people === null && ! in_array(null, $columns, true)) {
                // Tổng đang ẩn thì năm cột không được cùng hiện, cộng lại là ra tổng.
                $filled  = array_filter($counts);
                $columns = SmallCellGuard::protect($counts, $min, [...$forced, array_search(min($filled), $counts, true)]);
            }
            $rows[] = $this->row($item, $columns, $levels = $this->maskLevels($item, $columns, $min, fn (array $cells) => $moved("{$item->competency_id}|level", $cells)));
            foreach ($columns as $key => $value) {
                $shown["{$item->competency_id}|{$key}"] = $value;
            }
            foreach ($levels as $key => $value) {
                $shown["{$item->competency_id}|level|{$key}"] = $value;
            }
        }
        $last = [...$last, ...array_filter(['people' => $people, ...$shown], fn ($value) => $value !== null)];

        return ['masked' => true, 'people' => $people, 'rows' => $rows];
    }

    /** Bảng cấp là chi tiết của ba cột đầu: cột nào ẩn thì ẩn hết các cấp của cột đó, cột nào hiện thì che trong phạm vi cột đó. */
    private function maskLevels(GapSummaryItem $item, array $columns, int $min, callable $moved): array
    {
        $groups = ['below_min' => [], 'at_min_below_target' => [], 'meets_target' => []];
        foreach ($item->levelCounts() as $level => $count) {
            $groups[match (true) {
                $level < $item->min_level    => 'below_min',
                $level < $item->target_level => 'at_min_below_target',
                default                      => 'meets_target',
            }][$level] = $count;
        }
        $levels = [];
        foreach ($groups as $column => $cells) {
            $levels += $columns[$column] === null ? array_fill_keys(array_keys($cells), null) : SmallCellGuard::protect($cells, $min, $moved($cells));
        }
        ksort($levels);

        return $levels;
    }

    private function row(GapSummaryItem $item, array $columns, array $levels): array
    {
        // Một trong hai ô bị ẩn thì tổng cũng ẩn.
        $needs = $columns['at_min_below_target'] === null || $columns['below_min'] === null ? null : $columns['at_min_below_target'] + $columns['below_min'];

        return ['competency_id' => $item->competency_id, 'competency' => $item->competency_label, 'min_level' => $item->min_level, 'target_level' => $item->target_level, 'needs' => $needs, 'columns' => $columns, 'levels' => $levels];
    }
}
