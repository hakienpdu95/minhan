<?php

namespace App\Services;

use App\Models\LaborProfile;
use App\Models\RecruitmentDemand;
use App\Models\ReportingPeriod;
use App\Models\TrainingOffering;
use App\Support\ConfirmationTally;
use App\Support\SharedFigures;
use Illuminate\Support\Collection;

/**
 * Số tổng hợp toàn tỉnh cho trang điều hành. Chỉ ghép lại số mà SupplyDemandReport, CollectionProgress và TrainingOrderProgress
 * đã công bố (đã ẩn nhóm ít người), không truy vấn thêm hồ sơ lao động. Không phải chỉ tiêu HPI.
 */
class ExecutiveOverview
{
    private const TOP_JOBS = 10;

    /** Số kỳ tối đa trong bảng so sánh, tính cả kỳ đang xem. */
    private const PERIODS = 6;

    public function __construct(
        private readonly SupplyDemandReport $report,
        private readonly CollectionProgress $collection,
        private readonly TrainingOrderProgress $orders,
    ) {}

    /** @return Collection<int, ReportingPeriod> các kỳ đã có số liệu, mới nhất trước */
    public function periods(): Collection
    {
        $used = collect([LaborProfile::query(), RecruitmentDemand::withoutTenant(), TrainingOffering::withoutTenant()])
            ->flatMap(fn ($query) => $query->toBase()->distinct()->pluck('period_id'))->unique();

        return ReportingPeriod::whereIn('id', $used)->orderByDesc('starts_on')->orderBy('id')->get();
    }

    /** Như for(), nhưng những người mở trang trong cùng phút dùng chung một lần tính. Bộ đệm không giữ đối tượng nên kỳ được lưu bằng id rồi gắn lại. */
    public function shared(ReportingPeriod $period, Collection $periods): array
    {
        $known = $periods->keyBy('id');
        $kept  = SharedFigures::remember("dieu-hanh:{$period->id}", $periods, function () use ($period, $periods) {
            $data = $this->for($period, $periods);

            return ['history' => array_map(fn (array $row) => ['period' => $row['period']->id] + $row, $data['history'])] + array_diff_key($data, ['now' => 0, 'before' => 0]);
        });
        $history = array_map(fn (array $row) => ['period' => $known[$row['period']]] + $row, $kept['data']['history']);

        return ['tally' => SharedFigures::stamp($kept['data']['tally'], $kept['at']), 'now' => $history[0], 'before' => $history[1] ?? null, 'history' => $history] + $kept['data'];
    }

    /** @param  Collection<int, ReportingPeriod>  $periods  kết quả của periods() */
    public function for(ReportingPeriod $period, Collection $periods): array
    {
        $report = $this->report->forPeriod($period, null);
        $orders = $this->orders->forPeriod($period, $report);
        $older  = $periods->slice($periods->search(fn ($p) => $p->is($period)) + 1, self::PERIODS - 1);
        $rows   = [$this->summary($period, $report, $orders)];
        foreach ($older as $item) {
            $past   = $this->report->forPeriod($item, null);
            $rows[] = $this->summary($item, $past, $this->orders->forPeriod($item, $past));
        }
        $short = array_values(array_filter($report['matches'] ?? [], fn ($row) => $row['gap'] > 0));
        usort($short, fn ($a, $b) => [-$a['gap'], $a['key']] <=> [-$b['gap'], $b['key']]);

        return [
            'tally'    => ConfirmationTally::published($period, $report, null),
            'now'      => $rows[0],
            'before'   => $rows[1] ?? null,
            'history'  => $rows,
            'matched'  => $report['matches'] !== null,
            'jobs'     => array_slice($short, 0, self::TOP_JOBS),
            'progress' => array_map(fn (Collection $units) => ['total' => $units->count(), CollectionProgress::DONE => 0, CollectionProgress::PENDING => 0, CollectionProgress::MISSING => 0, ...$units->countBy('state')->all()], [
                'wards' => $this->collection->wards($period), 'demands' => $this->collection->demands($period), 'training' => $this->collection->training($period),
            ]),
            'states'   => array_count_values(array_column($orders['rows'], 'state')),
        ];
    }

    /** Một dòng của bảng so sánh. null = bị ẩn vì ít người, hoặc kỳ đó không lưu số này. */
    private function summary(ReportingPeriod $period, array $report, array $orders): array
    {
        $gaps = array_column($report['matches'] ?? [], 'gap');
        $sum  = fn (string $column) => array_sum(array_column($orders['rows'], $column));

        return [
            'period'      => $period,
            'frozen'      => $report['frozen'],
            'estimate'    => $report['estimate'],
            'total'       => $report['total'],
            'seeking'     => $report['status']['unemployed'],
            'rate'        => $report['rate'],
            'demand'      => $report['demand'],
            'confirmed'   => $report['confirmed'],
            'trained_rate' => $report['trained_rate'],
            'labor_missing' => ! $report['labor_force'],
            'quota'       => $report['training_jobs'] === null ? null : array_sum(array_column($report['training_jobs'], 'quota')),
            // Cộng các nghề đang thiếu và được công bố; không bù nghề thừa cho nghề thiếu.
            'shortage'    => $report['matches'] === null ? null : array_sum(array_filter($gaps, fn ($gap) => $gap > 0)),
            'short_jobs'  => $report['matches'] === null ? null : count(array_filter($gaps, fn ($gap) => $gap > 0)),
            'hidden_jobs' => count(array_filter($gaps, fn ($gap) => $gap === null)),
            // Đơn vẫn thay đổi sau khi chốt kỳ: ba số dưới tính lúc xem, orders là số lúc chốt.
            'orders'      => $report['orders'],
            'ordered'     => $sum('ordered'),
            'taken'       => $sum('taken'),
            'trained'     => $sum('trained'),
        ];
    }
}
