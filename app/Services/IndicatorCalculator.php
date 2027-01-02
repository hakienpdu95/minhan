<?php

namespace App\Services;

use App\Enums\DigitalSkillLevel;
use App\Enums\EmploymentStatus;
use App\Enums\ExchangeStatus;
use App\Enums\QualificationLevel;
use App\Enums\RecruitmentDemandStatus;
use App\Models\Membership;
use App\Models\RecruitmentDemand;
use App\Models\ReportingPeriod;
use App\Models\TrainingOrder;
use Illuminate\Support\Collection;
use Modules\GapAnalysis\Models\GapSummary;
use Modules\GapAnalysis\Models\GapSummaryItem;
use Modules\RoleProfile\Enums\RoleProfileStatus;
use Modules\RoleProfile\Models\RoleProfile;

/**
 * Tính tử số, mẫu số, độ phủ của các chỉ số trong IndicatorFormulas. Trả về số thật, chưa ẩn nhóm ít người: chỉ IndicatorRecorder (để lưu) và
 * IndicatorBoard (để ẩn rồi hiện) được gọi.
 */
class IndicatorCalculator
{
    /** Chiều chia: cả hệ thống; một bản tổng hợp khoảng cách; loại đơn; loại đơn của một đơn vị. */
    public const TOTAL = 'total';

    public const SUMMARY = 'gap_summary';

    public const ORDER_TYPE = 'order_type';

    public const ORDER_ORGANIZATION = 'order_organization';

    public function __construct(private readonly SupplyDemandReport $report) {}

    /** @return Collection<int, object> code, dimension_type, dimension_key, numerator, denominator (null = 0), covered_count, population_count, is_synthetic, details */
    public function compute(ReportingPeriod $period): Collection
    {
        return collect([...$this->labor($period), ...$this->gaps($period), ...$this->orders($period)]);
    }

    private function row(string $code, string $type, string $key, int $numerator, int $denominator, int $covered, int $population, bool $synthetic, array $details = []): object
    {
        return (object) ['code' => $code, 'dimension_type' => $type, 'dimension_key' => $key, 'numerator' => $numerator, 'denominator' => $denominator ?: null,
            'covered_count' => $covered, 'population_count' => $population, 'is_synthetic' => $synthetic, 'details' => $details];
    }

    private function labor(ReportingPeriod $period): array
    {
        [$works, $seeks, $none, $noDegree, $noDigital] = [EmploymentStatus::Employed->value, EmploymentStatus::Unemployed->value, QualificationLevel::Untrained->value, QualificationLevel::TrainedUncertified->value, DigitalSkillLevel::None->value];
        $force  = "employment_status IN ('{$works}', '{$seeks}')";
        $people = $this->report->confirmedPeople($period)->selectRaw("COUNT(*) total, COUNT(employment_status) stated, SUM({$force}) labor, SUM(employment_status = '{$seeks}') seeking,
            SUM({$force} AND qualification_level IS NOT NULL) known, SUM({$force} AND qualification_level <> '{$none}') trained, SUM({$force} AND qualification_level NOT IN ('{$none}', '{$noDegree}')) certified,
            SUM({$force} AND digital_skill_level IS NOT NULL) digital_known, SUM({$force} AND digital_skill_level <> '{$noDigital}') digital, SUM(labor_profiles.is_synthetic) synthetic")->first();
        $n      = array_map(intval(...), (array) $people);
        $demand = RecruitmentDemand::withoutTenant()->where('period_id', $period->id)->whereIn('recruitment_demands.status', [RecruitmentDemandStatus::Planned, RecruitmentDemandStatus::Confirmed])
            ->join('organizations', 'organizations.id', '=', 'recruitment_demands.organization_id')->toBase()
            ->selectRaw('SUM(quantity) total, SUM(CASE WHEN recruitment_demands.status = ? THEN quantity ELSE 0 END) confirmed, SUM(organizations.is_synthetic) synthetic', [RecruitmentDemandStatus::Confirmed->value])->first();
        $sample = $n['synthetic'] > 0;
        $total  = fn (string $code, int $numerator, int $denominator, int $covered, int $population, array $details = [], ?bool $mixed = null) => $this->row($code, self::TOTAL, self::TOTAL, $numerator, $denominator, $covered, $population, $mixed ?? $sample, $details);

        return [
            $total('HPI06', $n['trained'], $n['known'], $n['known'], $n['labor']),
            $total('HPI07', $n['certified'], $n['known'], $n['known'], $n['labor']),
            $total('HPI09', $n['digital'], $n['digital_known'], $n['digital_known'], $n['labor']),
            $total('HPI23', $n['seeking'], $n['labor'], $n['stated'], $n['total']),
            $total('HPI25', (int) $demand->confirmed, $n['seeking'], (int) $demand->confirmed, (int) $demand->total, ['planned' => (int) $demand->total - (int) $demand->confirmed], $sample || (int) $demand->synthetic > 0),
        ];
    }

    /** Bản đã chốt mới nhất của từng đơn vị và vị trí, chốt không sau ngày cuối kỳ. Bản chốt bất biến nên tính lại vẫn ra cùng số. */
    private function gaps(ReportingPeriod $period): array
    {
        $finalized = GapSummary::where('status', GapSummary::FINALIZED)->where('finalized_at', '<=', $period->ends_on->copy()->endOfDay());
        $latest    = (clone $finalized)->toBase()->groupBy('organization_id', 'job_position_id')->selectRaw('organization_id, job_position_id, MAX(version_no) version_no');
        $summaries = GapSummary::query()->select('gap_summaries.*')->joinSub($latest, 'latest', fn ($join) => $join->on('latest.organization_id', '=', 'gap_summaries.organization_id')
            ->on('latest.job_position_id', '=', 'gap_summaries.job_position_id')->on('latest.version_no', '=', 'gap_summaries.version_no'))->with('items.levels')->orderBy('gap_summaries.id')->get();

        [$meeting, $gap] = [[], []];
        foreach ($summaries as $summary) {
            $of   = ['organization_id' => $summary->organization_id, 'position_id' => $summary->job_position_id, 'before_period' => (int) $summary->finalized_at->lt($period->starts_on), 'reverify' => (int) $summary->items->sum('needs_reverification')];
            $size = $summary->items->count() * $summary->people_count;
            // Bản chốt trước khi có hai cột này thì không biết ai đạt đủ mọi năng lực.
            if ($summary->people_assessed !== null) {
                $meeting[] = $this->row('HPI14', self::SUMMARY, $summary->id, $summary->people_meeting_min, $summary->people_assessed, $summary->people_assessed, $summary->people_count, $summary->is_synthetic,
                    [...$of, 'cells' => ['meeting' => $summary->people_meeting_min, 'short' => $summary->people_assessed - $summary->people_meeting_min, 'unknown' => $summary->people_count - $summary->people_assessed]]);
            }
            $levels  = $summary->items->flatMap(fn (GapSummaryItem $item) => array_map(fn ($level, $people) => [$item->target_level, $level, $people], array_keys($item->levelCounts()), $item->levelCounts()));
            $unknown = fn (GapSummaryItem $item) => $item->insufficient_data + $item->needs_reverification;
            // Ô để ẩn nhóm ít người: số người ở năng lực có nhiều người thiếu nhất, vì bảng không cho biết cùng một người thiếu ở mấy năng lực.
            $gap[] = $this->row('HPI31', self::SUMMARY, $summary->id, $levels->sum(fn ($l) => max(0, $l[0] - $l[1]) * $l[2]), $levels->sum(fn ($l) => $l[0] * $l[2]), $size - $summary->items->sum($unknown), $size, $summary->is_synthetic,
                [...$of, 'cells' => ['people' => $summary->people_count, 'short' => (int) $summary->items->max(fn (GapSummaryItem $item) => $item->needsTraining()), 'unknown' => (int) $summary->items->max($unknown)]]);
        }
        $positions = ['positions_expected' => RoleProfile::withoutGlobalScopes()->whereNull('role_profiles.deleted_at')->where('role_profiles.status', RoleProfileStatus::Active)
                ->whereExists(Membership::query()->activeNow()->whereColumn('memberships.organization_id', 'role_profiles.organization_id')->whereColumn('memberships.position_id', 'role_profiles.job_position_id')->toBase())->count(),
            'positions' => $summaries->count()];

        return [...$meeting, ...$gap, $this->sum('HPI14', $meeting, [...$positions, 'uncounted' => $summaries->count() - count($meeting)]), $this->sum('HPI31', $gap, $positions)];
    }

    /** Toàn hệ thống: cộng tử số và cộng mẫu số, không lấy trung bình các tỷ lệ. */
    private function sum(string $code, array $rows, array $details): object
    {
        $rows = collect($rows);

        return $this->row($code, self::TOTAL, self::TOTAL, (int) $rows->sum('numerator'), (int) $rows->sum('denominator'), (int) $rows->sum('covered_count'), (int) $rows->sum('population_count'), $rows->contains('is_synthetic', true),
            [...$details, 'reverify' => (int) $rows->sum('details.reverify'), 'before_period' => (int) $rows->sum('details.before_period')]);
    }

    /** Xếp kỳ theo ngày cần. Số đã đào tạo lấy từ khai báo của cơ sở trên đơn, không đếm học viên, nên người thôi học không làm lệch hay trùng. */
    private function orders(ReportingPeriod $period): array
    {
        $orders = TrainingOrder::query()->toBase()->join('organizations', 'organizations.id', '=', 'training_orders.organization_id')
            ->whereNotNull('sent_at')->whereIn('training_orders.status', [ExchangeStatus::Accepted->value, ExchangeStatus::InProgress->value, ExchangeStatus::Completed->value, ExchangeStatus::Cancelled->value])
            ->where(fn ($q) => $q->whereBetween('needed_by', [$period->starts_on->toDateString(), $period->ends_on->toDateString()])->orWhere(fn ($w) => $w->whereNull('needed_by')->where('period_id', $period->id)))
            ->selectRaw('training_orders.organization_id, order_type, training_orders.status, quantity, COALESCE(trained_quantity, 0) trained, needed_by, DATE(completed_at) done_on, (training_orders.is_synthetic OR organizations.is_synthetic) sample')->get();
        $rows = [];
        foreach (['recruitment', 'upskilling'] as $type) {
            $mine   = $orders->where('order_type', $type);
            $rows[] = $this->completion(self::ORDER_TYPE, $type, $mine);
            foreach ($mine->groupBy('organization_id') as $organizationId => $own) {
                $rows[] = $this->completion(self::ORDER_ORGANIZATION, "{$organizationId}:{$type}", $own, ['organization_id' => $organizationId]);
            }
        }

        return $rows;
    }

    private function completion(string $dimension, string $key, Collection $orders, array $details = []): object
    {
        $taken  = $orders->where('status', '!=', ExchangeStatus::Cancelled->value);
        $dated  = $taken->whereNotNull('needed_by');
        $done   = $dated->where('status', ExchangeStatus::Completed->value);
        $onTime = (int) $done->filter(fn ($order) => $order->done_on <= $order->needed_by)->sum('trained');
        $late   = (int) $done->filter(fn ($order) => $order->done_on > $order->needed_by)->sum('trained');
        // Đơn chưa tới hạn mà chưa xong thì chưa biết đúng hạn hay trễ: không tính là 0%, chỉ đếm riêng.
        [$counted, $waiting] = $dated->partition(fn ($order) => $order->status === ExchangeStatus::Completed->value || $order->needed_by <= today()->toDateString());
        $size   = (int) $counted->sum('quantity');

        return $this->row('DON-DT', $dimension, $key, $onTime + $late, $size, $dated->count(), $taken->count(), $orders->contains(fn ($order) => (bool) $order->sample), [...$details,
            'cells'     => ['on_time' => $onTime, 'late' => $late, 'remaining' => $size - $onTime - $late],
            'orders'    => $dated->count(), 'not_due' => $waiting->count(), 'done' => $done->count(), 'cancelled' => $orders->count() - $taken->count(),
            'overdue'   => $dated->where('status', '!=', ExchangeStatus::Completed->value)->filter(fn ($order) => $order->needed_by < today()->toDateString())->count()]);
    }
}
