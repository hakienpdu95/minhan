<?php

namespace App\Services;

use App\Enums\ExchangeStatus;
use App\Enums\TrainingOrderType;
use App\Models\TrainingOrder;
use App\Support\SmallCellGuard;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/**
 * Đơn đào tạo nâng cao của mọi đơn vị, cho cấp trên theo dõi. Từng đơn chỉ có tên khóa và trạng thái; số người chỉ có ở mức tổng và đã ẩn nhóm
 * ít người. Học viên, ghi chú và năng lực đang thiếu của đơn vị không được đọc ở đây. Tách hẳn khỏi số "còn thiếu" của tuyển dụng.
 */
class UpskillingOverview
{
    /** @return array{orders: LengthAwarePaginator, statuses: array<string, array{orders: int, people: ?int}>, people: ?int, trained: ?int, untrained: ?int, hidden: bool} */
    public function build(?string $status = null): array
    {
        $sent   = fn () => TrainingOrder::query()->ofType(TrainingOrderType::Upskilling)->whereNotNull('sent_at');
        $totals = $sent()->groupBy('status')->selectRaw('status, COUNT(*) orders, SUM(quantity) people, SUM(COALESCE(trained_quantity, 0)) trained')->toBase()->get()->keyBy('status');
        $min    = (int) config('reporting.min_cell_size');
        $cells  = collect(ExchangeStatus::COUNTED)->mapWithKeys(fn (ExchangeStatus $case) => [$case->value => (int) ($totals[$case->value]->people ?? 0)])->all();
        $people = SmallCellGuard::protect($cells, $min);
        $sum    = array_sum($cells);
        // Đã đào tạo và chưa đào tạo cộng lại là số người của đơn hoàn thành: số đó ẩn thì ẩn cả hai.
        $done    = ExchangeStatus::Completed->value;
        $trained = (int) ($totals[$done]->trained ?? 0);
        $split   = $people[$done] === null ? ['trained' => null, 'untrained' => null] : SmallCellGuard::protect(['trained' => $trained, 'untrained' => $cells[$done] - $trained], $min);
        $shown   = [...array_values($people), ...array_values($split), $total = $sum > 0 && $sum < $min ? null : $sum];

        return [
            'orders'   => $sent()->when($status, fn ($q) => $q->where('status', $status))->select(['id', 'organization_id', 'provider_id', 'training_offering_id', 'course_name', 'status', 'needed_by', 'sent_at', 'completed_at'])
                ->with(['organization:id,name', 'provider:id,name', 'offering.academicMajor'])->latest('sent_at')->orderBy('id')->paginate(25, pageName: 'upskilling')->withQueryString(),
            'statuses' => collect(ExchangeStatus::cases())->filter(fn (ExchangeStatus $case) => isset($totals[$case->value]))->mapWithKeys(fn (ExchangeStatus $case) => [$case->value => [
                'orders' => (int) $totals[$case->value]->orders, 'people' => $people[$case->value] ?? null, 'counted' => array_key_exists($case->value, $people)]])->all(),
            'people'   => $total,
            ...$split,
            'hidden'   => in_array(null, $shown, true),
        ];
    }
}
