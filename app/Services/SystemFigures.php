<?php

namespace App\Services;

use App\Enums\ReportingPeriodStatus;
use App\Models\ReportingPeriod;
use App\Support\ConfirmationTally;
use App\Support\SharedFigures;
use Modules\GapAnalysis\Models\GapSummary;

/** Số toàn hệ thống cho ba trang xem, dùng chung qua SharedFigures. Nơi gọi đã kiểm quyền xem số toàn hệ thống. */
class SystemFigures
{
    public function __construct(private readonly SupplyDemandReport $report, private readonly IndicatorBoard $board, private readonly ExecutiveOverview $overview) {}

    /** @return array{report: array, tally: ?string} */
    public function supplyDemand(ReportingPeriod $period): array
    {
        $kept = SharedFigures::remember('cung-cau', $period, fn () => ['report' => $figures = $this->report->forPeriod($period, null), 'tally' => ConfirmationTally::published($period, $figures, null)]);

        return ['tally' => SharedFigures::stamp($kept['data']['tally'], $kept['at'])] + $kept['data'];
    }

    /** @return array{items: list<array<string, mixed>>, tally: ?string} */
    public function indicators(ReportingPeriod $period): array
    {
        // Đơn vị vừa chốt thêm một bản tổng hợp khoảng cách thì HPI14, HPI31 phải tính lại ngay, không đợi hết hạn.
        $latest = GapSummary::where('status', GapSummary::FINALIZED)->toBase()->selectRaw('COUNT(*) n, MAX(finalized_at) at')->first();
        $kept   = SharedFigures::remember('chi-so', $period, fn () => ['items' => $this->board->system($period),
            // Cùng một câu với trang Cung – cầu, để thấy chỉ số đang tính trên bao nhiêu hồ sơ và còn bao nhiêu hồ sơ chờ.
            'tally' => ConfirmationTally::published($period, $this->report->forPeriod($period, null), null)], "{$latest->n}:{$latest->at}");

        return ['tally' => SharedFigures::stamp($kept['data']['tally'], $kept['at'])] + $kept['data'];
    }

    /** Tính trước cho mọi kỳ chưa chốt đã có số liệu. @return int số kỳ */
    public function warm(): int
    {
        $periods = $this->overview->periods();
        $open    = $periods->where('status', '!=', ReportingPeriodStatus::Locked);
        foreach ($open as $period) {
            $this->supplyDemand($period);
            $this->indicators($period);
            $this->overview->shared($period, $periods);
        }

        return $open->count();
    }
}
