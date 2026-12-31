<?php

namespace App\Services;

use App\Enums\ExchangeStatus;
use App\Enums\RecruitmentDemandStatus;
use App\Enums\TrainingDataStatus;
use App\Models\RecruitmentDemand;
use App\Models\ReportingPeriod;
use App\Models\TrainingOffering;
use App\Models\TrainingOrder;
use App\Models\User;
use Closure;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Modules\ActivityLog\Core\ActivityLogger;
use Modules\RoleProfile\Models\JobCategory;

/**
 * Đơn đặt hàng đào tạo. Mỗi đơn dựa trên một nhu cầu đã xác nhận, không vượt phần tổ chức còn chưa đặt và phần nghề đó
 * còn thiếu trên toàn tỉnh. Khóa dòng kỳ báo cáo để hai đơn gửi cùng lúc không vượt tổng; kỳ đã chốt vẫn đặt được.
 */
class TrainingOrderWriter
{
    /** Đơn đã hoàn thành chỉ chiếm số người thực sự đã đào tạo; phần chưa dạy được đặt lại được. */
    private const TAKEN = 'SUM(COALESCE(trained_quantity, quantity))';

    public function __construct(private readonly SupplyDemandReport $report, private readonly PeriodNotifier $notifier) {}

    /**
     * Phần còn thiếu của từng nghề cấp 4 trên toàn tỉnh sau khi trừ các đơn đã đặt. null = không công bố vì ít người.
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

    public function place(RecruitmentDemand $demand, string $offeringId, int $quantity, ?string $neededBy, ?string $note, User $actor): TrainingOrder
    {
        $order = $this->locked($demand->period_id, function (ReportingPeriod $period) use ($demand, $offeringId, $quantity, $neededBy, $note, $actor) {
            $demand   = $this->confirmedDemand($demand->id);
            $offering = $this->offeringsFor($demand)->find($offeringId) ?? throw new DomainException('Cơ sở này không có ngành đã xác nhận cho nghề cần tuyển.');
            $code     = substr($demand->jobCategory->code, 0, 4);
            $left     = $this->shortages($period)[$code] ?? null;
            $own      = $this->unordered($demand);
            if ($quantity < 1 || $quantity > $own) {
                throw new DomainException($own > 0 ? "Số người đặt phải từ 1 đến {$own}, là phần nhu cầu chưa đặt." : 'Nhu cầu này đã đặt đủ.');
            }
            if ($left !== null && $quantity > $left) {
                throw new DomainException($left === 0 ? 'Toàn tỉnh không còn thiếu người cho nghề này, sau khi trừ các đơn đã đặt.' : "Toàn tỉnh chỉ còn thiếu {$left} người cho nghề này, sau khi trừ các đơn đã đặt.");
            }

            return $this->log('sent', TrainingOrder::create([
                'organization_id' => $demand->organization_id, 'provider_id' => $offering->organization_id, 'recruitment_demand_id' => $demand->id, 'period_id' => $period->id,
                'job_category_id' => $demand->job_category_id, 'academic_major_id' => $offering->academic_major_id,
                'quantity' => $quantity, 'needed_by' => $neededBy, 'note' => $note, 'sent_by' => $actor->id,
            ]), $actor);
        });
        $this->notifier->orderPlaced($order);

        return $order;
    }

    public function accept(TrainingOrder $order, ?string $note, User $actor): void
    {
        $this->change($order, 'accepted', $actor, function (TrainingOrder $fresh) use ($note, $actor) {
            // Nhu cầu có thể đã bị mở lại, hủy hoặc giảm sau khi gửi đơn.
            if ($fresh->status === ExchangeStatus::Pending && $fresh->quantity > $this->unordered($this->confirmedDemand($fresh->recruitment_demand_id), $fresh)) {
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
        return TrainingOrder::query()->whereIn('training_orders.status', ExchangeStatus::COUNTED);
    }

    private function confirmedDemand(string $id): RecruitmentDemand
    {
        $demand = RecruitmentDemand::withoutTenant()->with('jobCategory')->lockForUpdate()->findOrFail($id);
        if ($demand->status !== RecruitmentDemandStatus::Confirmed) {
            throw new DomainException('Nhu cầu tuyển dụng chưa được xác nhận, hoặc đã bị mở lại hay hủy.');
        }

        return $demand;
    }

    private function change(TrainingOrder $order, string $action, User $actor, Closure $apply): void
    {
        $this->locked($order->period_id, function () use ($order, $action, $actor, $apply) {
            $fresh = TrainingOrder::whereKey($order->id)->lockForUpdate()->firstOrFail();
            $apply($fresh);
            $this->log($action, $fresh, $actor);
        });
        in_array($action, ['accepted', 'rejected'], true) && $this->notifier->orderAnswered($order->refresh());
    }

    private function locked(string $periodId, Closure $action): mixed
    {
        return DB::transaction(fn () => $action(ReportingPeriod::whereKey($periodId)->lockForUpdate()->firstOrFail()));
    }

    private function log(string $action, TrainingOrder $order, User $actor): TrainingOrder
    {
        ActivityLogger::record('reporting', "training_order.{$action}", $order,
            ['actor_id' => $actor->id, 'provider_id' => $order->provider_id, 'quantity' => $order->quantity, 'trained_quantity' => $order->trained_quantity, 'note' => $order->closed_note ?? $order->response_note]);

        return $order;
    }
}
