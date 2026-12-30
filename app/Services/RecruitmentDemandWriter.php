<?php

namespace App\Services;

use App\Models\DataSource;
use App\Models\RecruitmentDemand;
use App\Models\ReportingPeriod;
use App\Models\User;
use Closure;
use DomainException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Modules\ActivityLog\Core\ActivityLogger;

/** Lối ghi nhu cầu tuyển dụng từ giao diện: khóa kỳ, khóa dòng, ghi nhật ký. */
class RecruitmentDemandWriter
{
    /** Nguồn gắn cho số do tổ chức tự nhập. */
    private const MANUAL_SOURCE = 'DOANH-NGHIEP';

    public function create(string $organizationId, string $periodId, string $jobCategoryId, string $wardCode, array $details, User $actor, array $competencyIds = []): RecruitmentDemand
    {
        return DB::transaction(function () use ($organizationId, $periodId, $jobCategoryId, $wardCode, $details, $actor, $competencyIds) {
            $this->lockPeriod($periodId);

            try {
                $demand = RecruitmentDemand::create([
                    'organization_id' => $organizationId, 'period_id' => $periodId, 'job_category_id' => $jobCategoryId,
                    'ward_code' => $wardCode, ...$details, 'data_source_id' => $this->manualSource(),
                    'entered_by' => $actor->id,
                ]);
            } catch (UniqueConstraintViolationException) {
                throw new DomainException('Nghề này ở xã này đã có trong kỳ (kể cả dòng đã hủy). Hãy sửa hoặc mở lại dòng đó.');
            }
            $demand->syncCompetencies($competencyIds);
            $this->log('created', $demand, $actor);

            return $demand;
        });
    }

    /**
     * @param  array<string, mixed>  $details  các trường trong RecruitmentDemand::DETAILS; trường vắng mặt thì giữ nguyên
     * @param  list<string>|null  $competencyIds  null = giữ nguyên
     */
    public function update(RecruitmentDemand $demand, array $details, User $actor, ?array $competencyIds = null): void
    {
        $this->change($demand, 'updated', $actor, function (RecruitmentDemand $fresh) use ($details, $actor, $competencyIds) {
            // Đã sửa tay thì không còn là số liệu của file nạp.
            $changed = $competencyIds !== null && $fresh->syncCompetencies($competencyIds);
            if ($fresh->fill($details)->isDirty() || $changed) {
                $fresh->update(['data_source_id' => $this->manualSource(), 'import_batch_id' => null, 'entered_by' => $actor->id]);
            }
        });
    }

    public function confirm(RecruitmentDemand $demand, User $actor): void
    {
        $this->change($demand, 'confirmed', $actor, fn (RecruitmentDemand $fresh) => $fresh->confirm($actor));
    }

    public function cancel(RecruitmentDemand $demand, User $actor): void
    {
        $this->change($demand, 'cancelled', $actor, fn (RecruitmentDemand $fresh) => $fresh->cancel());
    }

    public function reopen(RecruitmentDemand $demand, User $actor): void
    {
        $this->change($demand, 'reopened', $actor, fn (RecruitmentDemand $fresh) => $fresh->reopen());
    }

    private function change(RecruitmentDemand $demand, string $action, User $actor, Closure $apply): void
    {
        DB::transaction(function () use ($demand, $action, $actor, $apply) {
            $this->lockPeriod($demand->period_id);
            $fresh = RecruitmentDemand::withoutTenant()->whereKey($demand->id)->lockForUpdate()->firstOrFail();
            $from  = $fresh->quantity;
            $apply($fresh);
            $this->log($action, $fresh, $actor, ['old_quantity' => $from, 'fields' => implode(',', array_intersect(RecruitmentDemand::DETAILS, array_keys($fresh->getChanges())))]);
        });
    }

    private function lockPeriod(string $periodId): void
    {
        ReportingPeriod::whereKey($periodId)->lockForUpdate()->firstOrFail()->assertEditable();
    }

    private function manualSource(): string
    {
        return DataSource::where('code', self::MANUAL_SOURCE)->value('id')
            ?? throw new DomainException('Thiếu danh mục nguồn dữ liệu. Hãy chạy ReferenceDataSeeder.');
    }

    private function log(string $action, RecruitmentDemand $demand, User $actor, array $context = []): void
    {
        ActivityLogger::record('reporting', "recruitment_demand.{$action}", $demand,
            ['actor_id' => $actor->id, 'quantity' => $demand->quantity, ...$context]);
    }
}
