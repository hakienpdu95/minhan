<?php

namespace App\Services;

use App\Enums\ConsentPurpose;
use App\Enums\DataCategory;
use App\Enums\LaborProfileStatus;
use App\Enums\RecruitmentDemandStatus as DemandStatus;
use App\Enums\ReportingPeriodStatus as Status;
use App\Enums\TrainingDataStatus;
use App\Models\Consent;
use App\Models\LaborProfile;
use App\Models\RecruitmentDemand;
use App\Models\ReportingPeriod;
use App\Models\TrainingEquipment;
use App\Models\TrainingOffering;
use App\Models\User;
use App\Shared\Tenancy\TenantContext;
use App\Support\AreaScope;
use App\Support\ConfirmationTally;
use App\Support\CurrentPeriod;
use App\Support\Navigation;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/**
 * Thanh quy trình đầu các trang thu thập: mỗi bước của kỳ đang làm còn việc gì. Số đếm theo đúng phạm vi người xem thấy ở trang của
 * bước đó; bước ngoài quyền thì không có số.
 */
class PeriodFlow
{
    /** @return list<array{label: string, url: ?string, active: bool, hint: ?string, todo: bool}> */
    public function steps(User $user, ?ReportingPeriod $period): array
    {
        return array_map(function (array $step) use ($user, $period) {
            [$hint, $todo, $query] = ($step['url'] && $period ? $this->describe($step['route'], $user, $period) : null) ?? [null, false, []];

            return ['hint' => $hint, 'todo' => $todo && $period?->status !== Status::Locked]
                + ($query ? ['url' => route($step['route'], ['period' => $period->id, ...$query])] : []) + $step;
        }, Navigation::steps($user, $period?->id));
    }

    /** Đường dẫn khi đổi sang kỳ khác: ở nguyên trang và bộ lọc đang xem; trang của một bản ghi thì về danh sách của nó. */
    public function switchTo(ReportingPeriod $period): string
    {
        $name = (string) request()->route()?->getName();
        if ($name === 'backend.reporting-periods.show') {
            return route($name, $period);
        }
        $list = Str::endsWith($name, ['.index', '.create']) ? $name : Str::beforeLast($name, '.') . '.index';

        return route($list, ['period' => $period->id, ...request()->only(['type', 'stream', 'status', 'state', 'gap', 'consent', 'confirmation']),
            ...array_filter(['type' => request()->route('type')])]); // loại số liệu nằm trên đường dẫn
    }

    /** Người đã đồng ý cho dùng thông tin lao động nhưng chưa có hồ sơ trong kỳ. */
    public static function awaitingProfile(User $user, ReportingPeriod $period): Builder
    {
        return Consent::onPaperFor($user)->covering(DataCategory::LaborProfile, ConsentPurpose::LaborStatistics)
            ->whereDoesntHave('person.laborProfiles', fn ($q) => $q->where('period_id', $period->id))
            ->whereHas('person', fn ($q) => $q->whereNull('merged_into_person_id'));
    }

    /** @return array{0: ?string, 1: bool, 2: array<string, string>}|null */
    private function describe(string $route, User $user, ReportingPeriod $period): ?array
    {
        return match ($route) {
            'backend.reporting-periods.index'   => [$this->count(CurrentPeriod::all()->where('status', '!=', Status::Locked)->count(), 'kỳ đang mở'), false, []],
            'backend.reporting-periods.show'    => match ($period->status) {
                Status::Draft   => ['Chưa gửi duyệt', false, []],
                Status::Pending => ['Đang chờ duyệt', $user->can('reporting_period.approve') && $period->submitted_by !== $user->id, []],
                Status::Locked  => ['Đã chốt', false, []],
            },
            'backend.paper-consents.index'      => $this->consents($user, $period),
            'backend.labor-profiles.index'      => $this->profiles($user, $period),
            'backend.recruitment-demands.index' => $this->demands($user, $period),
            'backend.training-data.index'       => $this->training($user, $period),
            default                             => null,
        };
    }

    private function consents(User $user, ReportingPeriod $period): ?array
    {
        if (! $this->scoped($user) || $period->status !== Status::Draft) {
            return null;
        }
        $waiting = self::awaitingProfile($user, $period)->distinct()->count('person_id');

        return $waiting ? [$this->count($waiting, 'người chưa có hồ sơ'), true, ['state' => 'waiting']] : ['Đã nhập đủ hồ sơ', false, []];
    }

    private function profiles(User $user, ReportingPeriod $period): ?array
    {
        if (! $this->scoped($user)) {
            return null;
        }
        $tally = ConfirmationTally::of(AreaScope::for($user)->limitLaborProfiles(LaborProfile::visibleTo($this->organizationId($user))), $period);
        $total = $tally->entered;
        if ($tally->pending() > 0) {
            return [$this->count($tally->pending(), 'chờ xác nhận'), true, $user->can('labor.confirm') ? ['confirmation' => LaborProfileStatus::Pending->value] : []];
        }

        return [$total ? $this->count($total, 'hồ sơ') : 'Chưa có hồ sơ', $total === 0, []];
    }

    private function demands(User $user, ReportingPeriod $period): ?array
    {
        $area = AreaScope::for($user);
        if (! $area->reviewsDemands() && ! TenantContext::isSet()) {
            return null;
        }
        $query = $area->reviewsDemands() ? $area->limitDemands(RecruitmentDemand::withoutTenant())
            : RecruitmentDemand::where('organization_id', TenantContext::getOrganizationId());
        $counts = $query->where('period_id', $period->id)->where('status', '!=', DemandStatus::Cancelled)
            ->toBase()->groupBy('status')->selectRaw('status, COUNT(*) n')->pluck('n', 'status');

        return $this->confirmable((int) ($counts[DemandStatus::Planned->value] ?? 0), (int) $counts->sum(),
            $user->can('demand.confirm') ? ['status' => DemandStatus::Planned->value] : []);
    }

    private function training(User $user, ReportingPeriod $period): ?array
    {
        $province = AreaScope::allOrganizations($user) || $user->can('training_data.view');
        if (! $province && ! TenantContext::isSet()) {
            return null;
        }
        $counts = [];
        foreach (['offerings' => TrainingOffering::class, 'equipment' => TrainingEquipment::class] as $type => $model) {
            $counts[$type] = ($province ? $model::withoutTenant() : $model::where('organization_id', TenantContext::getOrganizationId()))
                ->where('period_id', $period->id)->toBase()->selectRaw('COUNT(*) total, COALESCE(SUM(status = ?), 0) pending', [TrainingDataStatus::Pending->value])->first();
        }
        $type = ! $counts['offerings']->pending && $counts['equipment']->pending ? ['type' => 'equipment'] : [];

        return $this->confirmable((int) ($counts['offerings']->pending + $counts['equipment']->pending), (int) ($counts['offerings']->total + $counts['equipment']->total),
            $type + ($user->can('training_data.confirm') ? ['status' => TrainingDataStatus::Pending->value] : []));
    }

    private function confirmable(int $pending, int $total, array $query): array
    {
        return match (true) {
            $pending > 0 => [$this->count($pending, 'chờ xác nhận'), true, $query],
            $total > 0   => [$this->count($total, 'đã xác nhận'), false, []],
            default      => ['Chưa có số liệu', true, []],
        };
    }

    private function scoped(User $user): bool
    {
        return AreaScope::allOrganizations($user) || TenantContext::isSet();
    }

    private function organizationId(User $user): ?string
    {
        return AreaScope::allOrganizations($user) ? null : TenantContext::getOrganizationId();
    }

    private function count(int $n, string $unit): string
    {
        return number_format($n, 0, ',', '.') . ' ' . $unit;
    }
}
