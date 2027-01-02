<?php

namespace App\Services;

use App\Enums\ExchangeStatus;
use App\Enums\RecruitmentDemandStatus;
use App\Enums\TrainingDataStatus;
use App\Enums\TrainingOrderType;
use App\Models\RecruitmentDemand;
use App\Models\ReportingPeriod;
use App\Models\TrainingOffering;
use App\Models\TrainingOrder;
use App\Models\User;
use App\Support\OpenPeriodEstimate;
use App\Support\OrderApproval;
use App\Support\Wording;
use Closure;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Modules\ActivityLog\Core\ActivityLogger;
use Modules\GapAnalysis\Models\GapSummary;
use Modules\GapAnalysis\Services\GapSummaryBuilder;
use Modules\RoleProfile\Models\JobCategory;

/**
 * Đơn đặt hàng đào tạo. Đơn tuyển dụng dựa trên một nhu cầu đã xác nhận, không vượt phần tổ chức còn chưa đặt và phần nghề đó
 * còn thiếu trên toàn tỉnh. Khóa dòng kỳ báo cáo để hai đơn gửi cùng lúc không vượt tổng; kỳ đã chốt vẫn đặt được.
 * Đơn nâng cao theo hạn mức của bản tổng hợp khoảng cách (UpskillingOrders) và khóa dòng vị trí thay cho kỳ.
 */
class TrainingOrderWriter
{
    /** Đơn đã hoàn thành chỉ chiếm số người thực sự đã đào tạo; phần chưa dạy được đặt lại được. */
    private const TAKEN = 'SUM(COALESCE(trained_quantity, quantity))';

    public function __construct(private readonly SupplyDemandReport $report, private readonly PeriodNotifier $notifier, private readonly UpskillingOrders $upskilling) {}

    /**
     * Phần còn thiếu của từng nghề cấp 4 trên toàn tỉnh sau khi trừ các đơn đã đặt. null = không công bố vì ít người. Kỳ chưa chốt thì dùng
     * đúng số đã làm tròn như trên màn hình: chặn theo số thật thì thử đặt vài lần là dò ra số thật.
     *
     * @return array<int|string, int|null>
     */
    public function shortages(ReportingPeriod $period): array
    {
        $ordered = $this->counted()->where('training_orders.period_id', $period->id)->join('job_categories', 'job_categories.id', '=', 'training_orders.job_category_id')
            ->groupByRaw('LEFT(job_categories.code, 4)')->selectRaw('LEFT(job_categories.code, 4) k, ' . self::TAKEN . ' n')->toBase()->pluck('n', 'k');

        return array_map(fn ($row) => $row['gap'] === null ? null : max(0, $row['gap'] - (int) ($ordered[$row['key']] ?? 0)),
            array_column($this->report->forPeriod($period, null)['matches'] ?? [], null, 'key'));
    }

    /** Số người của nhu cầu này chưa nằm trong đơn nào. */
    public function unordered(RecruitmentDemand $demand, ?TrainingOrder $except = null): int
    {
        return max(0, $demand->quantity - (int) $this->counted()->where('recruitment_demand_id', $demand->id)->when($except, fn ($q) => $q->whereKeyNot($except->id))->selectRaw(self::TAKEN . ' n')->toBase()->value('n'));
    }

    /** Ngành đã xác nhận trong kỳ, dạy ra đúng nghề của nhu cầu, ở tổ chức khác. */
    public function offeringsFor(RecruitmentDemand $demand): Builder
    {
        $code = substr($demand->jobCategory->code, 0, 4);

        return TrainingOffering::withoutTenant()->where('period_id', $demand->period_id)->where('organization_id', '!=', $demand->organization_id)
            ->where('status', TrainingDataStatus::Confirmed)->whereIn('job_category_id', JobCategory::where('code', 'like', "{$code}%")->select('id'));
    }

    /** Các đơn vị có ngành đã xác nhận trong kỳ, theo mã nghề 4 số. @return array<string, list<string>> */
    public function teachers(ReportingPeriod $period): array
    {
        return TrainingOffering::withoutTenant()->where('period_id', $period->id)->where('training_offerings.status', TrainingDataStatus::Confirmed)->join('job_categories', 'job_categories.id', '=', 'training_offerings.job_category_id')
            ->distinct()->toBase()->selectRaw('LEFT(job_categories.code, 4) job, training_offerings.organization_id unit')->get()->groupBy('job')->map(fn ($rows) => $rows->pluck('unit')->all())->all();
    }

    public function place(RecruitmentDemand $demand, string $offeringId, int $quantity, ?string $neededBy, ?string $note, User $actor): TrainingOrder
    {
        $order = $this->locked($demand->period_id, function (ReportingPeriod $period) use ($demand, $offeringId, $quantity, $neededBy, $note, $actor) {
            $demand   = $this->confirmedDemand($demand->id);
            $offering = $this->offeringsFor($demand)->find($offeringId) ?? throw new DomainException('Cơ sở này không có ngành đã xác nhận cho nghề cần tuyển.');
            $this->assertRoom($demand, $quantity, $period);

            return $this->release(TrainingOrder::create([
                'organization_id' => $demand->organization_id, 'provider_id' => $offering->organization_id, 'recruitment_demand_id' => $demand->id, 'period_id' => $period->id,
                'job_category_id' => $demand->job_category_id, 'academic_major_id' => $offering->academic_major_id,
                'quantity' => $quantity, 'needed_by' => $neededBy, 'note' => $note, 'sent_by' => $actor->id,
            ]), $actor);
        });
        $this->announce($order);

        return $order;
    }

    /**
     * Đơn nâng cao: năng lực nào, từ cấp nào tới cấp nào, bao nhiêu người.
     *
     * @param  list<array{competency_id: string, from_level: int, to_level: int, quantity: int}>  $lines
     */
    public function placeUpskilling(GapSummary $summary, string $offeringId, int $quantity, array $lines, string $neededBy, ?string $note, User $actor): TrainingOrder
    {
        $order = DB::transaction(function () use ($summary, $offeringId, $quantity, $lines, $neededBy, $note, $actor) {
            GapSummaryBuilder::lock($summary->job_position_id);
            $this->upskilling->assertFits($summary, $quantity, $lines);
            $this->upskilling->assertFresh($summary);
            $offering = $this->upskilling->offeringFor($summary, $offeringId, $lines);
            $order    = TrainingOrder::create([
                'order_type' => TrainingOrderType::Upskilling, 'organization_id' => $summary->organization_id, 'provider_id' => $offering->organization_id, 'gap_summary_id' => $summary->id,
                'training_offering_id' => $offering->id, 'quantity' => $quantity, 'needed_by' => $neededBy, 'note' => $note, 'sent_by' => $actor->id,
            ]);
            $labels = $summary->items()->pluck('competency_label', 'competency_id');
            foreach ($lines as $line) {
                $order->lines()->create([...$line, 'framework_version_id' => $summary->framework_version_id, 'competency_label' => $labels[$line['competency_id']]]);
            }

            return $this->release($order, $actor);
        });
        $this->announce($order);

        return $order;
    }

    /** Gửi lại bản nháp bị trả về. */
    public function submit(TrainingOrder $order, User $actor): void
    {
        $this->locked($order, function () use ($order, $actor) {
            $fresh = $this->lock($order);
            $this->assertStillFits($fresh);
            $this->release($fresh, $actor);
        });
        $this->announce($order->refresh());
    }

    public function approve(TrainingOrder $order, User $actor): void
    {
        $this->change($order, 'approved', $actor, function (TrainingOrder $fresh) use ($actor) {
            $this->assertStillFits($fresh);
            $fresh->approve($actor);
        });
        $this->announce($order->refresh());
    }

    public function returnToDraft(TrainingOrder $order, string $reason, User $actor): void
    {
        $this->change($order, 'returned', $actor, fn (TrainingOrder $fresh) => $fresh->returnToDraft($actor, $reason));
    }

    public function start(TrainingOrder $order, User $actor): void
    {
        $this->change($order, 'started', $actor, fn (TrainingOrder $fresh) => $fresh->start());
    }

    public function accept(TrainingOrder $order, ?string $note, User $actor): void
    {
        $this->change($order, 'accepted', $actor, function (TrainingOrder $fresh) use ($note, $actor) {
            if ($fresh->isUpskilling()) {
                $fresh->status === ExchangeStatus::Sent && $this->upskilling->snapshotCourse($fresh);
            // Nhu cầu có thể đã bị mở lại, hủy hoặc giảm sau khi gửi đơn.
            } elseif ($fresh->status === ExchangeStatus::Sent && $fresh->quantity > $this->unordered($this->confirmedDemand($fresh->recruitment_demand_id), $fresh)) {
                throw new DomainException('Nhu cầu tuyển dụng đã giảm xuống dưới số người trong đơn. Hãy từ chối để doanh nghiệp gửi lại.');
            }
            $fresh->accept($actor, $note);
        });
    }

    public function reject(TrainingOrder $order, string $note, User $actor): void
    {
        $this->change($order, 'rejected', $actor, fn (TrainingOrder $fresh) => $fresh->reject($actor, $note));
    }

    public function cancel(TrainingOrder $order, ?string $note, User $actor): void
    {
        $this->change($order, 'cancelled', $actor, fn (TrainingOrder $fresh) => $fresh->cancel($actor, $note));
    }

    public function complete(TrainingOrder $order, int $trained, User $actor): void
    {
        $this->change($order, 'completed', $actor, fn (TrainingOrder $fresh) => $fresh->complete($trained));
    }

    private function counted(): Builder
    {
        return TrainingOrder::query()->whereIn('training_orders.status', ExchangeStatus::HOLDING);
    }

    private function confirmedDemand(string $id): RecruitmentDemand
    {
        $demand = RecruitmentDemand::withoutTenant()->with('jobCategory')->lockForUpdate()->findOrFail($id);
        if ($demand->status !== RecruitmentDemandStatus::Confirmed) {
            throw new DomainException('Nhu cầu tuyển dụng chưa được xác nhận, hoặc đã bị mở lại hay hủy.');
        }

        return $demand;
    }

    /** Số người đặt không vượt phần nhu cầu chưa đặt và phần còn thiếu của nghề trên toàn tỉnh. */
    private function assertRoom(RecruitmentDemand $demand, int $quantity, ReportingPeriod $period, ?TrainingOrder $except = null): void
    {
        $own  = $this->unordered($demand, $except);
        $left = $this->shortages($period)[substr($demand->jobCategory->code, 0, 4)] ?? null;
        if ($left !== null && $except !== null && in_array($except->status, ExchangeStatus::HOLDING, true)) {
            $left += $except->quantity; // chính đơn này đang giữ chỗ trong phần đã trừ
        }
        if ($quantity < 1 || $quantity > $own) {
            throw new DomainException($own > 0 ? "Số người đặt phải từ 1 đến {$own}, là phần nhu cầu chưa đặt." : 'Nhu cầu này đã đặt đủ.');
        }
        if ($left !== null && $quantity > $left) {
            throw new DomainException($left === 0 ? Wording::scope() . ' không còn thiếu người cho nghề này, sau khi trừ các đơn đã đặt.' : Wording::scope() . ' chỉ còn thiếu ' . (OpenPeriodEstimate::applies($period) ? 'khoảng ' : '') . "{$left} người cho nghề này, sau khi trừ các đơn đã đặt.");
        }
    }

    /** Trước khi đơn ra khỏi đơn vị: nhu cầu hoặc hạn mức có thể đã đổi từ lúc lập. */
    private function assertStillFits(TrainingOrder $order): void
    {
        $order->isUpskilling() ? $this->upskilling->assertOrderFits($order)
            : $this->assertRoom($this->confirmedDemand($order->recruitment_demand_id), $order->quantity, $order->period, $order);
    }

    /** Rời bản nháp theo cách gửi mà đơn vị đã đặt. */
    private function release(TrainingOrder $order, User $actor): TrainingOrder
    {
        $order->submit(OrderApproval::of($order->organization_id));

        return $this->log($order->status === ExchangeStatus::Sent ? 'sent' : 'submitted', $order, $actor);
    }

    private function announce(TrainingOrder $order): void
    {
        $order->status === ExchangeStatus::Sent ? $this->notifier->orderPlaced($order) : $this->notifier->orderAwaitingApproval($order);
    }

    private function change(TrainingOrder $order, string $action, User $actor, Closure $apply): void
    {
        $this->locked($order, function () use ($order, $action, $actor, $apply) {
            $fresh = $this->lock($order);
            $apply($fresh);
            $this->log($action, $fresh, $actor);
        });
        $order->refresh();
        if (in_array($action, ['approved', 'returned', 'accepted', 'rejected'], true) || ($action === 'completed' && $order->isUpskilling())) {
            $this->notifier->orderAnswered($order);
        }
    }

    private function lock(TrainingOrder $order): TrainingOrder
    {
        return TrainingOrder::whereKey($order->id)->lockForUpdate()->firstOrFail();
    }

    /** Khóa kỳ báo cáo (đơn tuyển dụng) hoặc vị trí (đơn nâng cao) trước khi đọc hạn mức. */
    private function locked(TrainingOrder|string $on, Closure $action): mixed
    {
        return DB::transaction(function () use ($on, $action) {
            if ($on instanceof TrainingOrder && $on->isUpskilling()) {
                GapSummaryBuilder::lock($on->gapSummary->job_position_id);

                return $action(null);
            }

            return $action(ReportingPeriod::whereKey($on instanceof TrainingOrder ? $on->period_id : $on)->lockForUpdate()->firstOrFail());
        });
    }

    private function log(string $action, TrainingOrder $order, User $actor): TrainingOrder
    {
        ActivityLogger::record('reporting', "training_order.{$action}", $order,
            ['actor_id' => $actor->id, 'provider_id' => $order->provider_id, 'quantity' => $order->quantity, 'trained_quantity' => $order->trained_quantity, 'note' => $order->closed_note ?? $order->response_note ?? $order->returned_reason]);

        return $order;
    }
}
