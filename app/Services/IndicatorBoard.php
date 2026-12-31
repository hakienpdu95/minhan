<?php

namespace App\Services;

use App\Enums\ReportingPeriodStatus;
use App\Enums\TrainingOrderType;
use App\Models\Indicator;
use App\Models\IndicatorValue;
use App\Models\ReportingPeriod;
use App\Services\IndicatorCalculator as Calc;
use App\Support\IndicatorFormulas;
use App\Support\OpenPeriodEstimate;
use App\Support\SmallCellGuard;
use Illuminate\Support\Collection;
use Modules\RoleProfile\Models\JobPosition;

/**
 * Nơi duy nhất đưa chỉ số ra trang hoặc file. system() là số của mọi đơn vị, đã ẩn nhóm ít người ngay từ đây; organization() là số thật của một
 * đơn vị, chỉ gọi cho người quản lý của chính đơn vị đó. Kỳ đã chốt chỉ đọc số đã lưu lúc chốt, không tính bù.
 */
class IndicatorBoard
{
    /** Trạng thái của một con số. */
    public const OK = 'ok';

    public const HIDDEN = 'hidden';

    public const EMPTY = 'empty';

    public const MISSING = 'missing';

    /** Có đơn hạn trong kỳ nhưng chưa đơn nào tới hạn. */
    public const NOT_DUE = 'not_due';

    /** Các chỉ số lấy số từ bảng Cung – cầu: mã => tên tỷ lệ trong SupplyDemandReport. */
    private const SHARES = ['HPI06' => 'trained', 'HPI07' => 'certified', 'HPI09' => 'digital'];

    /** Đang dựng số của kỳ chưa chốt cho người ngoài đơn vị: số người phải làm tròn. */
    private bool $estimate = false;

    public function __construct(private readonly IndicatorCalculator $calculator, private readonly SupplyDemandReport $report) {}

    /** @return list<array<string, mixed>> */
    public function system(ReportingPeriod $period): array
    {
        $rows   = $this->rows($period);
        $report = $this->report->forPeriod($period, null);
        $min    = (int) config('reporting.min_cell_size');
        $items  = [];
        $this->estimate = OpenPeriodEstimate::applies($period);
        foreach (IndicatorFormulas::codes() as $code) {
            $own   = $rows->where('code', $code);
            $total = $own->firstWhere('dimension_type', Calc::TOTAL);
            array_push($items, ...match (true) {
                $rows->isEmpty()                    => [$this->item($code, null, ['state' => self::MISSING])],
                in_array($code, ['HPI14', 'HPI31'], true) => [$this->positions($code, $total, $own->where('dimension_type', Calc::SUMMARY), $min)],
                $code === 'DON-DT'                  => $own->where('dimension_type', Calc::ORDER_TYPE)->map(fn ($row) => $this->completion($row, $row->dimension_key, $row->dimension_key === TrainingOrderType::Upskilling->value ? $min : null))->values()->all(),
                default                             => [$this->labor($code, $total, $report)],
            });
        }

        return $items;
    }

    /** Số thật của một đơn vị: đạt chuẩn, khoảng cách và đơn do đơn vị đặt. */
    public function organization(ReportingPeriod $period, string $organizationId): array
    {
        $this->estimate = false;
        $rows  = $this->rows($period);
        $items = [];
        foreach (['HPI14', 'HPI31'] as $code) {
            $own     = $rows->where('code', $code)->where('dimension_type', Calc::SUMMARY)->where('details.organization_id', $organizationId);
            $items[] = $rows->isEmpty() ? $this->item($code, null, ['state' => self::MISSING]) : $this->positions($code, null, $own, null);
        }
        foreach (TrainingOrderType::cases() as $type) {
            $row     = $rows->where('dimension_type', Calc::ORDER_ORGANIZATION)->firstWhere('dimension_key', "{$organizationId}:{$type->value}");
            $items[] = $row ? $this->completion($row, $type->value, null) : $this->item('DON-DT', null, ['state' => $rows->isEmpty() ? self::MISSING : self::EMPTY, 'name' => $this->orderName($type->value)]);
        }

        return $items;
    }

    /** @return Collection<int, object> rỗng khi kỳ chốt trước khi có phần chỉ số */
    private function rows(ReportingPeriod $period): Collection
    {
        return $period->status !== ReportingPeriodStatus::Locked ? $this->calculator->compute($period)
            : IndicatorValue::with('indicator:id,code')->where('period_id', $period->id)->whereHas('dataSource', fn ($q) => $q->where('code', IndicatorRecorder::SOURCE))->get()->toBase()
                ->map(fn (IndicatorValue $value) => (object) [...$value->only(['dimension_type', 'dimension_key', 'covered_count', 'population_count', 'is_synthetic', 'details', 'formula_status', 'approval_ref']),
                    'code' => $value->indicator->code, 'numerator' => (int) $value->numerator, 'denominator' => $value->denominator === null ? null : (int) $value->denominator]);
    }

    /** Lấy tử, mẫu từ đúng các ô đã công bố ở bảng Cung – cầu (gồm cả đính chính đã duyệt), nên hai trang không lệch và không lộ thêm gì. */
    private function labor(string $code, object $row, array $report): array
    {
        [$employed, $seeking] = [$report['status']['employed'], $report['status']['unemployed']];
        if ($code === 'HPI25') {
            $planned = $report['demand'] - $report['confirmed'];

            return $this->item($code, $row, $seeking === null ? ['state' => self::HIDDEN] : ['numerator' => $report['confirmed'], 'denominator' => $seeking, 'covered' => $report['confirmed'], 'population' => $report['demand']], array_filter([
                $planned > 0 ? "Tham khảo: còn {$this->number($planned)} chỗ dự kiến chưa xác nhận, không cộng vào chỉ số." : null,
                $seeking === 0 ? 'Không có người tìm việc nào nên không chia được.' : null,
            ]));
        }
        if ($code === 'HPI23') {
            $unknown = $report['status'][SupplyDemandReport::UNKNOWN] ?? null;

            return $this->item($code, $row, $employed === null || $seeking === null ? ['state' => self::HIDDEN] : ['numerator' => $seeking, 'denominator' => $employed + $seeking,
                'covered' => $unknown === null || $report['total'] === null ? null : $report['total'] - $unknown, 'population' => $unknown === null ? null : $report['total']]);
        }
        $share = $report['shares'][self::SHARES[$code]];

        return $this->item($code, $row, $share === null ? ['state' => self::HIDDEN] : ['numerator' => $share['numerator'], 'denominator' => $share['denominator'], 'covered' => $share['denominator'], 'population' => $share['population']]);
    }

    /**
     * HPI14, HPI31: tổng cộng từ các bản tổng hợp, kèm từng vị trí (không nêu tên đơn vị).
     *
     * @param  Collection<int, object>  $rows  mỗi dòng là một bản tổng hợp
     * @param  int|null  $min  null = số thật, không ẩn
     */
    private function positions(string $code, ?object $total, Collection $rows, ?int $min): array
    {
        $groups = $rows->groupBy('details.position_id');
        $sum    = fn (Collection $set) => $this->people(['numerator' => (int) $set->sum('numerator'), 'denominator' => (int) $set->sum('denominator') ?: null, 'covered' => (int) $set->sum('covered_count'), 'population' => (int) $set->sum('population_count')]);
        $cells  = fn (Collection $set) => collect($set->first()->details['cells'])->map(fn ($n, $key) => (int) $set->sum(fn ($row) => $row->details['cells'][$key]))->all();
        $shown  = $min === null ? ['total' => true, 'rows' => $groups->keys()->all()] : SmallCellGuard::protectRows($groups->map($cells)->all(), $min);
        $meta   = $total ?? ($rows->isEmpty() ? null : (object) [...(array) $rows->first(), 'is_synthetic' => $rows->contains('is_synthetic', true), 'details' => ['reverify' => $rows->sum('details.reverify'), 'before_period' => $rows->sum('details.before_period')]]);
        $more   = $meta?->details ?? [];
        $small  = fn (int $n) => $min !== null && $n > 0 && $n < $min ? "dưới {$min}" : $this->number($this->people([$n])[0]);
        $names  = JobPosition::withoutGlobalScopes()->whereIn('id', $groups->keys())->pluck('name', 'id');
        $list   = $groups->map(fn (Collection $set, string $id) => ['name' => $names[$id] ?? 'Vị trí đã xóa', ...in_array($id, $shown['rows'], true) ? $this->figure($code, $sum($set)) : ['state' => self::HIDDEN, 'value' => null]])
            ->sortBy([['name', 'asc']])->values()->all();

        return $this->item($code, $meta, match (true) {
            $rows->isEmpty()     => ['state' => self::EMPTY],
            ! $shown['total']    => ['state' => self::HIDDEN],
            default              => $sum($rows),
        }, array_filter([
            isset($more['positions_expected']) ? "Có bản tổng hợp đã chốt ở {$more['positions']}/{$more['positions_expected']} vị trí đang có người giữ và có hồ sơ đang hiệu lực." : null,
            ($more['reverify'] ?? 0) > 0 ? "Cần xác minh lại: {$small((int) $more['reverify'])} lượt năng lực, không vào tử số và mẫu số, chỉ làm giảm độ phủ." : null,
            ($more['before_period'] ?? 0) > 0 ? "{$this->number($more['before_period'])} bản tổng hợp chốt từ trước kỳ này." : null,
            ($more['uncounted'] ?? 0) > 0 ? "{$this->number($more['uncounted'])} bản tổng hợp chốt trước khi hệ thống đếm người đạt đủ mọi năng lực, chưa tính vào đây." : null,
        ]), $list);
    }

    private function completion(object $row, string $type, ?int $min): array
    {
        $d      = $row->details;
        $cells  = $min === null ? $d['cells'] : SmallCellGuard::protect($d['cells'], $min);
        $hidden = in_array(null, $cells, true);

        // Số người trong đơn tuyển dụng do doanh nghiệp khai; chỉ đơn nâng cao mới là người đang làm ở một đơn vị.
        $people = $min === null ? fn (array $n) => $n : $this->people(...);
        $cells  = $people($cells);
        $wait   = $d['not_due'] ?? 0;

        return $this->item('DON-DT', $row, ['name' => $this->orderName($type), 'estimate' => $this->estimate && $min !== null] + match (true) {
            $row->denominator === null => ['state' => $wait > 0 ? self::NOT_DUE : self::EMPTY],
            $hidden                    => ['state' => self::HIDDEN],
            default                    => [...$people(['numerator' => $row->numerator, 'denominator' => $row->denominator]), 'covered' => $row->covered_count, 'population' => $row->population_count],
        }, array_filter([
            $wait > 0 ? ($row->denominator === null ? "Chưa có đơn tới hạn ({$wait} đơn hạn trong kỳ)." : "{$wait} đơn chưa tới hạn, chưa tính vào đây.") : null,
            $row->denominator === null ? null : "{$d['done']}/" . ($d['orders'] - $wait) . ' đơn tới hạn hoặc xong sớm đã hoàn thành' . ($hidden ? '.' : ": {$this->number($cells['on_time'])} người đúng hạn, {$this->number($cells['late'])} người sau hạn."),
            $d['overdue'] > 0 ? "{$d['overdue']} đơn quá ngày cần mà chưa xong, vẫn nằm trong mẫu số." : null,
            $d['cancelled'] > 0 ? "{$d['cancelled']} đơn hủy sau khi gửi, không tính." : null,
        ]));
    }

    /** Số người đưa cho người ngoài đơn vị ở kỳ chưa chốt thì làm tròn; còn lại giữ nguyên. */
    private function people(array $counts): array
    {
        return $this->estimate ? OpenPeriodEstimate::all($counts) : $counts;
    }

    private function orderName(string $type): string
    {
        return 'Hoàn thành đơn đào tạo ' . ($type === TrainingOrderType::Upskilling->value ? 'nâng cao' : 'tuyển dụng');
    }

    /** @param  array<string, mixed>  $figure  state, hoặc numerator, denominator, covered, population */
    private function item(string $code, ?object $row, array $figure, array $notes = [], array $breakdown = []): array
    {
        $indicator = $this->dictionary()[$code] ?? null;
        $formula   = IndicatorFormulas::find($code);
        $figure    = $this->figure($code, $figure);
        if ($figure['coverage'] !== null && $figure['coverage'] < config('reporting.min_coverage')) {
            $notes[] = 'Độ phủ dưới ' . config('reporting.min_coverage') . '%, chưa đại diện.';
        }

        return ['code' => $code, 'name' => $indicator?->name ?? $code, 'unit' => $formula['unit'], 'target' => $indicator?->target_text, 'formula' => $formula, ...$figure,
            // Kỳ đã chốt giữ trạng thái công thức lúc chốt; kỳ chưa chốt theo trạng thái hiện nay.
            'estimate'     => $figure['estimate'] ?? $this->estimate,
            'status'       => $row->formula_status ?? ($indicator?->isApproved() ? IndicatorValue::APPROVED : IndicatorValue::TRACKING),
            'approval_ref' => $row?->approval_ref ?? null, 'sample' => (bool) ($row->is_synthetic ?? false), 'notes' => array_values($notes), 'breakdown' => $breakdown];
    }

    /** Trạng thái và giá trị đã làm tròn. Ẩn hay chưa có thì mọi con số đều là null, không để lọt qua độ phủ. */
    private function figure(string $code, array $figure): array
    {
        $formula = IndicatorFormulas::find($code);
        $blank   = ['numerator' => null, 'denominator' => null, 'covered' => null, 'population' => null];
        $state   = $figure['state'] ?? (($figure['denominator'] ?? 0) > 0 ? self::OK : self::EMPTY);
        if ($state !== self::OK) {
            return [...array_diff_key($figure, $blank), ...$blank, 'state' => $state, 'value' => null, 'coverage' => null];
        }

        return [...$figure, 'state' => $state, 'value' => round($figure['numerator'] / $figure['denominator'] * $formula['multiplier'], $formula['multiplier'] === 100 ? 1 : 2),
            'coverage' => ($figure['population'] ?? 0) > 0 ? round($figure['covered'] / $figure['population'] * 100, 1) : null];
    }

    /** @return Collection<string, Indicator> */
    private function dictionary(): Collection
    {
        return once(fn () => Indicator::whereIn('code', IndicatorFormulas::codes())->get()->keyBy('code'));
    }

    private function number(int|float $n): string
    {
        return number_format($n, 0, ',', '.');
    }
}
