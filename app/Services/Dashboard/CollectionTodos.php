<?php

namespace App\Services\Dashboard;

use Closure;
use App\Enums\CorrectionStatus;
use App\Enums\ExchangeStatus;
use App\Enums\LaborProfileStatus;
use App\Enums\PermissionEnum as P;
use App\Enums\RecruitmentDemandStatus;
use App\Enums\ReportingPeriodStatus;
use App\Enums\RoleEnum;
use App\Enums\TrainingDataStatus;
use App\Models\LaborProfile;
use App\Models\PeriodCorrection;
use App\Models\PersonMerge;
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
                $items[] = $this->item($period, 'workflow_approval', 'Kỳ đang chờ duyệt, chốt', route('backend.reporting-periods.show', $period), 'Duyệt');
            }
        }
        if ($this->holds($user, P::REPORTING_PERIOD_SUBMIT)) {
            foreach (ReportingPeriod::where('status', ReportingPeriodStatus::Draft)->whereNotNull('returned_at')->orderBy('returned_at')->get() as $period) {
                $items[] = $this->item($period, 'data_missing', "Kỳ bị trả lại: {$period->returned_reason}", route('backend.reporting-periods.show', $period), 'Sửa, gửi lại');
            }
        }
        array_push($items, ...$this->corrections($user));
        foreach (ReportingPeriod::where('status', ReportingPeriodStatus::Draft)->orderByDesc('starts_on')->limit(self::MAX_DRAFTS)->get() as $period) {
            array_push($items, ...$this->entry($user, $period), ...$this->confirmation($user, $period), ...$this->oversight($user, $period));
        }

        return [...$items, ...$this->orders($user)];
    }

    /** Đính chính chờ duyệt, bị trả lại, và kỳ đã chốt còn người bị đếm hai lần sau khi gộp hồ sơ. */
    private function corrections(User $user): array
    {
        $items = [];
        if ($this->holds($user, P::REPORTING_PERIOD_APPROVE)) {
            foreach (PeriodCorrection::with('period')->where('status', CorrectionStatus::Pending)->where('created_by', '!=', $user->id)->orderBy('submitted_at')->get() as $correction) {
                $items[] = $this->item($correction->period, 'workflow_approval', "Đính chính số {$correction->number} chờ duyệt", route('backend.period-corrections.show', $correction), 'Duyệt');
            }
        }
        if ($this->holds($user, P::REPORTING_PERIOD_SUBMIT)) {
            foreach (PeriodCorrection::with('period')->where('status', CorrectionStatus::Draft)->whereNotNull('returned_reason')->where('created_by', $user->id)->get() as $correction) {
                $items[] = $this->item($correction->period, 'data_missing', "Đính chính số {$correction->number} bị trả lại", route('backend.period-corrections.show', $correction), 'Sửa, gửi lại');
            }
            foreach (ReportingPeriod::whereIn('id', PersonMerge::whereNull('unmerged_at')->whereNotNull('duplicate_periods')->get()->flatMap->duplicate_periods->unique())->get() as $period) {
                if ($count = PersonMerge::awaitingCorrection($period->id)->count()) {
                    $items[] = $this->item($period, 'data_missing', "Chờ lập đính chính: {$count} người bị đếm hai lần", route('backend.period-corrections.index', ['period' => $period->id]), 'Lập đính chính');
                }
            }
        }

        return $items;
    }

    /** Đơn chờ tổ chức mình trả lời hoặc duyệt nội bộ, và đơn của mình bị trả lại; không tính đơn do chính người này phải nhường người khác xử lý. */
    private function orders(User $user): array
    {
        if (! TenantContext::isSet()) {
            return [];
        }
        $own    = TenantContext::getOrganizationId();
        $others = fn () => TrainingOrder::where('sent_by', '!=', $user->id);

        return array_values(array_filter([
            $this->holds($user, P::TRAINING_ORDER_RESPOND) ? $this->orderItem(fn () => $others()->where('provider_id', $own), ExchangeStatus::Sent, 'đơn đặt hàng đào tạo chờ trả lời', 'Trả lời') : null,
            $this->holds($user, P::TRAINING_ORDER_APPROVE) ? $this->orderItem(fn () => $others()->where('organization_id', $own), ExchangeStatus::PendingApproval, 'đơn đào tạo chờ duyệt nội bộ', 'Duyệt') : null,
            $this->holds($user, P::TRAINING_ORDER_PLACE) ? $this->orderItem(fn () => TrainingOrder::where('organization_id', $own)->where('sent_by', $user->id), ExchangeStatus::Draft, 'đơn đào tạo bị trả lại', 'Xem lại') : null,
        ]));
    }

    /** Đơn tuyển dụng xem theo kỳ nên mở đúng kỳ của đơn chờ lâu nhất; đơn nâng cao không theo kỳ và luôn có trên trang. */
    private function orderItem(Closure $orders, ExchangeStatus $status, string $title, string $badge): ?array
    {
        $count = $orders()->where('status', $status)->count();

        return $count === 0 ? null : ['type' => 'workflow_approval', 'title' => "{$count} {$title}", 'subtitle' => 'Kết nối đào tạo', 'badge' => $badge, 'badge_color' => 'info',
            'link' => route('backend.training-orders.index', array_filter(['status' => $status->value, 'period' => $orders()->where('status', $status)->whereNotNull('period_id')->oldest()->value('period_id')]))];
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
        $org = AreaScope::allOrganizations($user) ? null : (TenantContext::isSet() ? TenantContext::getOrganizationId() : false);
        if ($this->holds($user, P::LABOR_CONFIRM) && $org !== false
            && $count = $others($area->limitLaborProfiles(LaborProfile::visibleTo($org))->where('labor_profiles.status', LaborProfileStatus::Pending))) {
            $items[] = $this->item($period, 'workflow_approval', "{$count} hồ sơ lao động chờ xác nhận",
                route('backend.labor-profiles.index', ['period' => $period->id, 'confirmation' => LaborProfileStatus::Pending->value]), 'Xác nhận');
        }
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
            $items[] = $this->item($period, 'data_missing', "{$count} cảnh báo cần xem trước khi gửi duyệt", route('backend.reporting-periods.show', $period), 'Kiểm tra');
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
