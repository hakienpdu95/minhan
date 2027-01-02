<?php

namespace App\Services;

use App\Enums\AccountLifecycleStatus;
use App\Enums\RecruitmentDemandStatus as DemandStatus;
use App\Enums\LaborProfileStatus;
use App\Enums\RoleEnum;
use App\Enums\SubmissionStream;
use App\Enums\TrainingDataStatus;
use App\Models\LaborProfile;
use App\Models\PeriodSubmission;
use App\Models\RecruitmentDemand;
use App\Models\ReportingPeriod;
use App\Models\TrainingEquipment;
use App\Models\TrainingOffering;
use App\Models\User;
use App\Models\Ward;
use App\Shared\Tenancy\Models\Organization;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Xã nào, tổ chức nào đã nộp số liệu của một kỳ, tính trên toàn tỉnh.
 *
 * Chưa có danh sách đơn vị phải nộp do Sở ban hành, nên tạm coi là phải nộp: mọi xã đang hoạt động, và tổ chức có tài khoản
 * nhập liệu đang hoạt động (org_manager cho nhu cầu, training_center cho đào tạo). Khi có danh sách thì chỉ sửa expected().
 */
class CollectionProgress
{
    public const MISSING = 'missing';

    public const PENDING = 'pending';

    public const DONE = 'done';

    /**
     * Chỉ cho biết xã đã có hồ sơ, còn hồ sơ chờ xác nhận hay chưa có gì, không trả về số người: xã ít hồ sơ sẽ lộ nhóm nhỏ.
     *
     * @return Collection<int, array{name: string, detail: string, state: string}>
     */
    public function wards(ReportingPeriod $period): Collection
    {
        $covered  = LaborProfile::visibleTo(null)->where('period_id', $period->id)->whereNotNull('ward_code')->toBase()
            ->groupBy('ward_code')->selectRaw('ward_code, SUM(labor_profiles.status = ?) pending', [LaborProfileStatus::Pending->value])->pluck('pending', 'ward_code');
        $handed   = $this->submissions($period, SubmissionStream::Labor);
        $officers = DB::table('user_wards')->join('users', 'users.id', '=', 'user_wards.user_id')
            ->whereIn('users.id', $this->accounts(RoleEnum::WardOfficer)->select('users.id'))
            ->orderBy('users.name')->get(['user_wards.ward_code', 'users.name'])->groupBy('ward_code');

        if (config('reporting.province_code') === null) {
            return collect(); // không triển khai theo tỉnh thì không có luồng theo xã
        }

        return Ward::where('province_code', config('reporting.province_code'))->where('is_active', true)->orderBy('name')->get(['ward_code', 'name'])
            ->toBase()->map(fn (Ward $ward) => [
                'name'   => $ward->name,
                'detail' => ($officers->get($ward->ward_code)?->pluck('name')->join(', ') ?? 'Chưa gán cán bộ') . $this->handed($handed, $ward->ward_code),
                'state'  => match (true) { ! $covered->has($ward->ward_code) => self::MISSING, $covered[$ward->ward_code] > 0 => self::PENDING, default => self::DONE },
            ]);
    }

    /** @return Collection<int, array{name: string, detail: string, state: string}> */
    public function demands(ReportingPeriod $period): Collection
    {
        $counts = RecruitmentDemand::withoutTenant()->toBase()->where('period_id', $period->id)->where('status', '!=', DemandStatus::Cancelled)
            ->groupBy('organization_id')->selectRaw('organization_id, COUNT(*) total, SUM(status = ?) pending', [DemandStatus::Planned->value])
            ->get()->keyBy('organization_id');

        $handed = $this->submissions($period, SubmissionStream::Demands);

        return $this->organizations(RoleEnum::OrgManager, $counts->keys()->merge($handed->keys()))->map(function (Organization $organization) use ($counts, $handed) {
            $count = $counts->get($organization->id);

            return $this->withHanded($handed, $organization->id, $this->row($organization->name, (int) $count?->total, (int) $count?->pending, 'nhu cầu'));
        });
    }

    /**
     * Đã khai ngành mới tính là đã nộp; thiết bị chỉ ghi kèm.
     *
     * @return Collection<int, array{name: string, detail: string, state: string}>
     */
    public function training(ReportingPeriod $period): Collection
    {
        $counts = fn (string $model) => $model::withoutTenant()->toBase()->where('period_id', $period->id)
            ->groupBy('organization_id')->selectRaw('organization_id, COUNT(*) total, SUM(status = ?) pending', [TrainingDataStatus::Pending->value])
            ->get()->keyBy('organization_id');
        [$offerings, $equipment] = [$counts(TrainingOffering::class), $counts(TrainingEquipment::class)];

        $handed = $this->submissions($period, SubmissionStream::Training);

        return $this->organizations(RoleEnum::TrainingCenter, $offerings->keys()->merge($equipment->keys())->merge($handed->keys()))->map(function (Organization $organization) use ($offerings, $equipment, $handed) {
            [$majors, $tools] = [$offerings->get($organization->id), $equipment->get($organization->id)];
            $row  = $this->row($organization->name, (int) $majors?->total, (int) $majors?->pending, 'ngành');
            $tool = $this->row('', (int) $tools?->total, (int) $tools?->pending, 'dòng thiết bị');

            return $this->withHanded($handed, $organization->id,
                array_replace($row, ['detail' => "{$row['detail']} · {$tool['detail']}", 'state' => $row['state'] === self::DONE && $tool['state'] === self::PENDING ? self::PENDING : $row['state']]));
        });
    }

    /** @return Collection<string, PeriodSubmission> */
    private function submissions(ReportingPeriod $period, SubmissionStream $stream): Collection
    {
        return PeriodSubmission::where('period_id', $period->id)->where('stream', $stream)->get()->toBase()->keyBy('scope_key');
    }

    private function handed(Collection $submissions, string $key): string
    {
        $submission = $submissions->get($key);

        return $submission ? " · {$submission->status->label()}" . ($submission->is_late ? ', trễ hạn' : '') : '';
    }

    /** Tổ chức nộp mà không có số liệu là báo "không phát sinh", không phải chưa nộp. */
    private function withHanded(Collection $submissions, string $key, array $row): array
    {
        $empty = $row['state'] === self::MISSING && $submissions->get($key)?->locksUnit();

        return array_replace($row, ['detail' => ($empty ? 'Không phát sinh' : $row['detail']) . $this->handed($submissions, $key), 'state' => $empty ? self::DONE : $row['state']]);
    }

    private function row(string $name, int $total, int $pending, string $unit): array
    {
        return [
            'name'   => $name,
            'detail' => match (true) {
                $total === 0 => "Chưa khai {$unit}",
                $pending > 0 => "{$total} {$unit}, {$pending} chờ xác nhận",
                default      => "{$total} {$unit}, đã xác nhận hết",
            },
            'state'  => match (true) { $total === 0 => self::MISSING, $pending > 0 => self::PENDING, default => self::DONE },
        ];
    }

    /** Tổ chức phải nộp, cộng với tổ chức đã có số liệu dù không có tài khoản (nạp hộ). */
    private function organizations(RoleEnum $role, Collection $withData): Collection
    {
        return Organization::where(fn ($q) => $q->whereIn('id', $this->expected($role))->orWhereIn('id', $withData))->orderBy('name')->get(['id', 'name'])->toBase();
    }

    /** @return Collection<int, string> */
    private function expected(RoleEnum $role): Collection
    {
        return $this->accounts($role)->distinct()->pluck('model_has_roles.organization_id');
    }

    private function accounts(RoleEnum $role): Builder
    {
        return User::withoutGlobalScopes()->toBase()->join('model_has_roles', 'model_has_roles.model_id', '=', 'users.id')->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->where('roles.name', $role->value)->where('users.status', AccountLifecycleStatus::Active);
    }
}
