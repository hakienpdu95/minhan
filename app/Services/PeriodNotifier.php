<?php

namespace App\Services;

use App\Enums\AccountLifecycleStatus;
use App\Enums\PermissionEnum as P;
use App\Enums\SubmissionStatus;
use App\Enums\SubmissionStream as Stream;
use App\Models\PeriodCorrection;
use App\Models\PeriodSubmission;
use App\Models\ReportingPeriod;
use App\Models\TrainingOrder;
use App\Models\User;
use App\Notifications\PeriodNotice;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/** Ai nhận thông báo gì trong quy trình một kỳ. Gửi sau khi giao dịch xong; gửi hỏng thì ghi lỗi, không làm hỏng thao tác chính. */
class PeriodNotifier
{
    public function opened(ReportingPeriod $period): void
    {
        $due = $period->due_on ? " Hạn nộp {$period->due_on->format('d/m/Y')}." : '';
        $this->send($this->holders(P::LABOR_MANAGE, P::DEMAND_MANAGE, P::TRAINING_DATA_MANAGE), 'period_opened', "Mở kỳ {$period->code}", "Bắt đầu nhập số liệu được.{$due}",
            route('backend.period-submissions.index', ['period' => $period->id]), 'info', ['period_id' => $period->id]);
    }

    /** Nhắc từng tài khoản nhập liệu về số đơn vị họ còn chưa nộp. */
    public function dueSoon(ReportingPeriod $period, int $days): int
    {
        $sent = 0;
        foreach ($this->unitsLeft($period) as $userId => $count) {
            $this->send(User::withoutGlobalScopes()->whereKey($userId)->get(), 'period_due_soon', "Kỳ {$period->code}: còn {$days} ngày là hết hạn nộp", "Bạn còn {$count} phần số liệu chưa nộp.",
                route('backend.period-submissions.index', ['period' => $period->id]), 'warning', ['period_id' => $period->id, 'units' => $count]);
            $sent++;
        }

        return $sent;
    }

    public function periodSubmitted(ReportingPeriod $period): void
    {
        $this->send($this->holders(P::REPORTING_PERIOD_APPROVE)->where('id', '!=', $period->submitted_by), 'period_pending', "Kỳ {$period->code} chờ duyệt", 'Kiểm tra số liệu rồi duyệt chốt hoặc trả lại.',
            route('backend.reporting-periods.show', $period), 'info', ['period_id' => $period->id]);
    }

    public function periodReturned(ReportingPeriod $period): void
    {
        $this->send($this->holders(P::REPORTING_PERIOD_SUBMIT), 'period_returned', "Kỳ {$period->code} bị trả lại", 'Xem lý do ở trang kỳ báo cáo, sửa rồi gửi lại.',
            route('backend.reporting-periods.show', $period), 'warning', ['period_id' => $period->id]);
    }

    public function periodLocked(ReportingPeriod $period): void
    {
        $this->send($this->holders(P::REPORTING_PERIOD_SUBMIT), 'period_locked', "Kỳ {$period->code} đã chốt", 'Số liệu đã được lưu cố định.',
            route('backend.reporting-periods.show', $period), 'success', ['period_id' => $period->id]);
    }

    public function submissionReturned(PeriodSubmission $submission): void
    {
        $this->send(User::withoutGlobalScopes()->whereKey($submission->submitted_by)->get(), 'submission_returned', "Kỳ {$submission->period->code}: phần {$submission->stream->noun()} bị trả lại", 'Xem lý do ở trang Nộp số liệu, sửa rồi nộp lại.',
            route('backend.period-submissions.index', ['period' => $submission->period_id]), 'warning', ['period_id' => $submission->period_id, 'submission_id' => $submission->id]);
    }

    public function orderPlaced(TrainingOrder $order): void
    {
        $this->send($this->holders(P::TRAINING_ORDER_RESPOND)->where('organization_id', $order->provider_id), 'training_order_placed', 'Có đơn đặt hàng đào tạo mới', "{$order->quantity} người, chờ trả lời.",
            $this->orderUrl($order), 'info', ['order_id' => $order->id, 'quantity' => $order->quantity]);
    }

    /** Người lập không tự duyệt đơn của mình nên không báo cho họ. */
    public function orderAwaitingApproval(TrainingOrder $order): void
    {
        $this->send($this->holders(P::TRAINING_ORDER_APPROVE)->where('organization_id', $order->organization_id)->where('id', '!=', $order->sent_by), 'training_order_approval', 'Đơn đào tạo chờ duyệt nội bộ', "{$order->quantity} người.",
            $this->orderUrl($order), 'info', ['order_id' => $order->id, 'quantity' => $order->quantity]);
    }

    private function orderUrl(TrainingOrder $order): string
    {
        return $order->isUpskilling() ? route('backend.training-orders.show', $order) : route('backend.training-orders.index', ['period' => $order->period_id]);
    }

    public function orderAnswered(TrainingOrder $order): void
    {
        $this->send(User::withoutGlobalScopes()->whereKey($order->sent_by)->get(), 'training_order_answered', "Đơn đặt hàng đào tạo: {$order->status->label()}", "{$order->quantity} người.",
            $this->orderUrl($order), 'info', ['order_id' => $order->id, 'quantity' => $order->quantity]);
    }

    public function correctionSubmitted(PeriodCorrection $correction): void
    {
        $this->correction($correction, $this->holders(P::REPORTING_PERIOD_APPROVE)->where('id', '!=', $correction->created_by), 'chờ duyệt', 'info');
    }

    public function correctionReturned(PeriodCorrection $correction): void
    {
        $this->correction($correction, User::withoutGlobalScopes()->whereKey($correction->created_by)->get(), 'bị trả lại', 'warning');
    }

    public function correctionApproved(PeriodCorrection $correction): void
    {
        $this->correction($correction, $this->holders(P::REPORTING_PERIOD_SUBMIT, P::LABOR_STATISTICS), 'đã duyệt', 'success');
    }

    private function correction(PeriodCorrection $correction, Collection $users, string $what, string $severity): void
    {
        $this->send($users, 'period_correction', "Đính chính số {$correction->number} của kỳ {$correction->period->code} {$what}", "{$correction->items()->count()} con số.",
            route('backend.period-corrections.show', $correction), $severity, ['period_id' => $correction->period_id, 'correction_id' => $correction->id]);
    }

    private function send(Collection $users, string $type, string $title, string $body, string $url, string $severity, array $meta): void
    {
        DB::afterCommit(fn () => rescue(fn () => Notification::send($users, new PeriodNotice($type, $title, $body, $url, $severity, $meta))));
    }

    /** @return Collection<int, User> tài khoản đang hoạt động có một trong các quyền, ở bất kỳ tổ chức nào */
    private function holders(P ...$permissions): Collection
    {
        $names = array_column($permissions, 'value');

        return User::withoutGlobalScopes()->where('status', AccountLifecycleStatus::Active)->where(fn ($q) => $q
            ->whereIn('id', DB::table('model_has_roles as m')->join('role_has_permissions as r', 'r.role_id', '=', 'm.role_id')->join('permissions as p', 'p.id', '=', 'r.permission_id')
                ->whereIn('p.name', $names)->select('m.model_id'))
            ->orWhereIn('id', DB::table('model_has_permissions as m')->join('permissions as p', 'p.id', '=', 'm.permission_id')->whereIn('p.name', $names)->select('m.model_id')))->get();
    }

    /** @return array<string, int> id tài khoản => số phần chưa nộp */
    private function unitsLeft(ReportingPeriod $period): array
    {
        $done = PeriodSubmission::where('period_id', $period->id)->whereIn('status', SubmissionStatus::LOCKING)->get(['stream', 'scope_key'])
            ->groupBy(fn ($row) => $row->stream->value)->map(fn ($rows) => $rows->pluck('scope_key')->all());
        $left = [];
        $wards = DB::table('user_wards')->whereNotIn('ward_code', $done[Stream::Labor->value] ?? [])->get(['user_id', 'ward_code'])->countBy('user_id');
        foreach ([Stream::Labor, Stream::Demands, Stream::Training] as $stream) {
            foreach ($this->holders($stream->submitPermission()) as $user) {
                $n = $stream === Stream::Labor ? ($wards[$user->id] ?? 0)
                    : (int) ($user->organization_id !== null && ! in_array($user->organization_id, $done[$stream->value] ?? [], true));
                $n > 0 && $left[$user->id] = ($left[$user->id] ?? 0) + $n;
            }
        }

        return $left;
    }
}
