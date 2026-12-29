<?php

namespace App\Services\Dashboard;

use App\Enums\ExchangeStatus;
use App\Enums\PermissionEnum as P;
use App\Enums\RecruitmentDemandStatus;
use App\Enums\ReportingPeriodStatus;
use App\Enums\RoleEnum;
use App\Enums\TrainingDataStatus;
use App\Models\EquipmentBooking;
use App\Models\LaborProfile;
use App\Models\RecruitmentDemand;
use App\Models\ReportingPeriod;
use App\Models\TrainingEquipment;
use App\Models\TrainingOffering;
use App\Models\TrainingOrder;
use App\Models\User;
use App\Services\CollectionProgress;
use App\Services\PeriodChecklist;
use App\Shared\Tenancy\TenantContext;
use App\Support\AreaScope;

/** Việc cần làm của một người trong các kỳ số liệu đang mở, cho mục "Cần xử lý" ở Dashboard. */
class CollectionTodos
{
    /** Kỳ nháp mới nhất; kỳ cũ hơn hiếm khi còn mở và sẽ làm danh sách dài vô ích. */
    private const MAX_DRAFTS = 2;

    public function __construct(private readonly CollectionProgress $progress, private readonly PeriodChecklist $checklist) {}

    /** @return list<array{type: string, title: string, subtitle: string, link: string, badge: string, badge_color: string}> */
    public function for(User $user): array
    {
        $items = [];
        if ($this->holds($user, P::REPORTING_PERIOD_APPROVE)) {
            foreach (ReportingPeriod::where('status', ReportingPeriodStatus::Pending)->where('submitted_by', '!=', $user->id)->orderBy('submitted_at')->get() as $period) {
                $items[] = $this->item($period, 'workflow_approval', 'Kỳ đang chờ duyệt, chốt', route('backend.reporting-periods.index'), 'Duyệt');
            }
        }
        foreach (ReportingPeriod::where('status', ReportingPeriodStatus::Draft)->orderByDesc('starts_on')->limit(self::MAX_DRAFTS)->get() as $period) {
            array_push($items, ...$this->entry($user, $period), ...$this->confirmation($user, $period), ...$this->oversight($user, $period));
        }

        return [...$items, ...$this->exchanges($user)];
    }

    /** Đơn của tổ chức khác đang chờ tổ chức mình trả lời; không tính đơn do chính người này gửi. */
    private function exchanges(User $user): array
    {
        if (! TenantContext::isSet()) {
            return [];
        }
        $items = [];
        foreach ([
            [P::TRAINING_ORDER_RESPOND, TrainingOrder::class, 'đơn đặt hàng đào tạo', route('backend.training-orders.index', ['status' => ExchangeStatus::Pending->value])],
            [P::EQUIPMENT_SHARE_MANAGE, EquipmentBooking::class, 'đơn mượn thiết bị', route('backend.equipment-shares.index', ['tab' => 'bookings'])],
        ] as [$permission, $model, $label, $link]) {
            $pending = fn () => $model::where('provider_id', TenantContext::getOrganizationId())->where('status', ExchangeStatus::Pending)->where('sent_by', '!=', $user->id);
            if ($this->holds($user, $permission) && $count = $pending()->count()) {
                // Đơn đặt hàng xem theo kỳ, nên mở đúng kỳ của đơn chờ lâu nhất.
                $period  = $model === TrainingOrder::class ? '&period=' . $pending()->oldest()->value('period_id') : '';
                $items[] = ['type' => 'workflow_approval', 'title' => "{$count} {$label} chờ trả lời", 'subtitle' => 'Kết nối đào tạo', 'link' => $link . $period, 'badge' => 'Trả lời', 'badge_color' => 'info'];
            }
        }

        return $items;
    }

    /** Việc của người nhập số liệu. */
    private function entry(User $user, ReportingPeriod $period): array
    {
        $items = [];
        $wards = AreaScope::for($user)->wardCodes;
        if ($wards !== null) {
            $missing = count($wards) - LaborProfile::visibleTo(null)->where('period_id', $period->id)->whereIn('ward_code', $wards)->distinct()->count('ward_code');
            $link    = route('backend.labor-profiles.index', ['period' => $period->id]);
            if ($wards === []) {
                $items[] = $this->item($period, 'data_missing', 'Tài khoản chưa được gán xã, hãy liên hệ quản trị viên', $link);
            } elseif ($missing > 0) {
                $items[] = $this->item($period, 'data_missing', "{$missing}/" . count($wards) . ' xã bạn phụ trách chưa có hồ sơ lao động', $link);
            }
        }

        $organizationId = TenantContext::isSet() ? TenantContext::getOrganizationId() : null;
        $empty = fn (string $model) => ! $model::withoutTenant()->where('period_id', $period->id)->where('organization_id', $organizationId)
            ->when($model === RecruitmentDemand::class, fn ($q) => $q->where('status', '!=', RecruitmentDemandStatus::Cancelled))->exists();
        if ($organizationId && $user->hasRole(RoleEnum::OrgManager->value) && $empty(RecruitmentDemand::class)) {
            $items[] = $this->item($period, 'data_missing', 'Tổ chức của bạn chưa khai nhu cầu tuyển dụng', route('backend.recruitment-demands.index', ['period' => $period->id]));
        }
        if ($organizationId && $user->hasRole(RoleEnum::TrainingCenter->value)) {
            foreach (['offerings' => [TrainingOffering::class, 'ngành đang dạy'], 'equipment' => [TrainingEquipment::class, 'thiết bị thực hành']] as $type => [$model, $label]) {
                if ($empty($model)) {
                    $items[] = $this->item($period, 'data_missing', "Tổ chức của bạn chưa khai {$label}", route('backend.training-data.index', ['type' => $type, 'period' => $period->id]));
                }
            }
        }

        return $items;
    }

    /** Dòng chờ người này xác nhận; không tính dòng do chính họ nhập vì họ không được xác nhận. */
    private function confirmation(User $user, ReportingPeriod $period): array
    {
        $items  = [];
        $others = fn ($query) => $query->where('period_id', $period->id)->where(fn ($q) => $q->whereNull('entered_by')->orWhere('entered_by', '!=', $user->id))->count();
        $area   = AreaScope::for($user);
        if ($this->holds($user, P::DEMAND_CONFIRM) && $area->reviewsDemands()
            && $count = $others($area->limitDemands(RecruitmentDemand::withoutTenant())->where('status', RecruitmentDemandStatus::Planned))) {
            $items[] = $this->item($period, 'workflow_approval', "{$count} nhu cầu tuyển dụng chờ xác nhận",
                route('backend.recruitment-demands.index', ['period' => $period->id, 'status' => RecruitmentDemandStatus::Planned->value]), 'Xác nhận');
        }
        if ($this->holds($user, P::TRAINING_DATA_CONFIRM) && $this->holds($user, P::TRAINING_DATA_VIEW)) {
            foreach (['offerings' => [TrainingOffering::class, 'ngành đang dạy'], 'equipment' => [TrainingEquipment::class, 'dòng thiết bị']] as $type => [$model, $label]) {
                if ($count = $others($model::withoutTenant()->where('status', TrainingDataStatus::Pending))) {
                    $items[] = $this->item($period, 'workflow_approval', "{$count} {$label} chờ xác nhận",
                        route('backend.training-data.index', ['type' => $type, 'period' => $period->id, 'status' => TrainingDataStatus::Pending->value]), 'Xác nhận');
                }
            }
        }

        return $items;
    }

    /** Đôn đốc và gửi duyệt. */
    private function oversight(User $user, ReportingPeriod $period): array
    {
        $items = [];
        if ($this->holds($user, P::LABOR_STATISTICS) || $this->holds($user, P::REPORTING_PERIOD_SUBMIT)) {
            $missing = fn ($rows) => $rows->where('state', CollectionProgress::MISSING)->count();
            $parts   = array_filter([
                ($n = $missing($this->progress->wards($period))) ? "{$n} xã" : null,
                ($n = $missing($this->progress->demands($period))) ? "{$n} doanh nghiệp" : null,
                ($n = $missing($this->progress->training($period))) ? "{$n} cơ sở đào tạo" : null,
            ]);
            if ($parts) {
                $items[] = $this->item($period, 'data_missing', implode(', ', $parts) . ' chưa nộp số liệu', route('backend.collection-progress.index', ['period' => $period->id]), 'Đôn đốc');
            }
        }
        if ($this->holds($user, P::REPORTING_PERIOD_SUBMIT) && $count = count(array_merge(...array_column($this->checklist->for($period), 'warnings')))) {
            $items[] = $this->item($period, 'data_missing', "{$count} cảnh báo cần xem trước khi gửi duyệt", route('backend.reporting-periods.index'), 'Kiểm tra');
        }

        return $items;
    }

    private function item(ReportingPeriod $period, string $type, string $title, string $link, string $badge = 'Chưa nộp'): array
    {
        return ['type' => $type, 'title' => $title, 'subtitle' => "Kỳ {$period->code}", 'link' => $link, 'badge' => $badge, 'badge_color' => $type === 'data_missing' ? 'warning' : 'info'];
    }

    private function holds(User $user, P $permission): bool
    {
        return $user->hasRole('super-admin') || $user->checkPermissionTo($permission->value);
    }
}
