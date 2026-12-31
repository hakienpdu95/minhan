<?php

namespace App\Services;

use App\Enums\LaborProfileStatus;
use App\Enums\RecruitmentDemandStatus;
use App\Enums\SubmissionStatus as Status;
use App\Enums\SubmissionStream as Stream;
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
use App\Shared\Tenancy\TenantContext;
use App\Support\AreaScope;
use Closure;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Modules\ActivityLog\Core\ActivityLogger;

/**
 * Đơn vị nộp, mở lại; nơi nhận trả lại hoặc nhận số liệu của kỳ. Đơn vị là xã với hồ sơ lao động, là tổ chức với hai luồng kia.
 * Nộp là hết phần của đơn vị; xác nhận từng dòng vẫn làm được sau khi nộp.
 */
class PeriodSubmissions
{
    public function __construct(private readonly PeriodNotifier $notifier) {}

    /** @return list<array{stream: Stream, key: string, name: string}> phần mà người này được nộp */
    public function unitsOf(User $user): array
    {
        $units = [];
        if ($this->holds($user, Stream::Labor->submitPermission()->value)) {
            foreach (Ward::whereIn('ward_code', AreaScope::for($user)->wardCodes ?? [])->orderBy('name')->get() as $ward) {
                $units[] = ['stream' => Stream::Labor, 'key' => $ward->ward_code, 'name' => $ward->name];
            }
        }
        if (TenantContext::isSet() && $organization = Organization::find(TenantContext::getOrganizationId())) {
            foreach ([Stream::Demands, Stream::Training] as $stream) {
                $this->holds($user, $stream->submitPermission()->value) && $units[] = ['stream' => $stream, 'key' => $organization->id, 'name' => $organization->name];
            }
        }

        return $units;
    }

    /** @return Builder<PeriodSubmission> đơn vị mà người này là nơi nhận */
    public function reviewable(User $user): Builder
    {
        $area = AreaScope::for($user);

        return PeriodSubmission::query()->where(function (Builder $query) use ($user, $area) {
            $query->whereRaw('1 = 0');
            foreach (Stream::cases() as $stream) {
                if (! $this->holds($user, $stream->reviewPermission()->value) || ($stream === Stream::Demands && ! $area->reviewsDemands())) {
                    continue;
                }
                $query->orWhere(fn (Builder $q) => $q->where('stream', $stream)
                    ->when($stream === Stream::Demands, fn (Builder $d) => $d->whereIn('scope_key', $area->limitDemands(RecruitmentDemand::withoutTenant())->select('organization_id'))));
            }
        });
    }

    /** @return array{total: int, unconfirmed: int} */
    public function countsOf(ReportingPeriod $period, Stream $stream, string $key): array
    {
        $count = fn ($query, string $status) => (array) $query->where('period_id', $period->id)->toBase()
            ->selectRaw('COUNT(*) total, COALESCE(SUM(status = ?), 0) unconfirmed', [$status])->first();
        $rows = match ($stream) {
            Stream::Labor    => [$count(LaborProfile::visibleTo(null)->where('ward_code', $key), LaborProfileStatus::Pending->value)],
            Stream::Demands  => [$count(RecruitmentDemand::withoutTenant()->where('organization_id', $key)->where('status', '!=', RecruitmentDemandStatus::Cancelled), RecruitmentDemandStatus::Planned->value)],
            Stream::Training => array_map(fn (string $model) => $count($model::withoutTenant()->where('organization_id', $key), TrainingDataStatus::Pending->value), [TrainingOffering::class, TrainingEquipment::class]),
        };

        return ['total' => (int) array_sum(array_column($rows, 'total')), 'unconfirmed' => (int) array_sum(array_column($rows, 'unconfirmed'))];
    }

    public function submit(ReportingPeriod $period, Stream $stream, string $key, User $actor): PeriodSubmission
    {
        $this->assertOwnUnit($actor, $stream, $key);

        return $this->locked($period, function (ReportingPeriod $fresh) use ($stream, $key, $actor) {
            $submission = $this->row($fresh, $stream, $key) ?? new PeriodSubmission(['period_id' => $fresh->id, 'stream' => $stream, 'scope_key' => $key,
                'ward_code' => $stream === Stream::Labor ? $key : null, 'organization_id' => $stream === Stream::Labor ? $actor->organization_id : $key]);
            if ($submission->exists && $submission->locksUnit()) {
                throw new DomainException('Phần này đã nộp rồi.');
            }
            $counts = $this->countsOf($fresh, $stream, $key);
            if ($stream === Stream::Labor && $counts['total'] === 0) {
                throw new DomainException('Xã chưa có hồ sơ lao động nào trong kỳ để nộp.');
            }
            $submission->forceFill([
                'status' => Status::Submitted, 'submitted_by' => $actor->id, 'submitted_at' => now(), 'unconfirmed_count' => $counts['unconfirmed'],
                // Nộp lại sau khi bị trả thì không tính trễ thêm lần nữa.
                'is_late' => $submission->exists ? $submission->is_late : $fresh->due_on !== null && today()->gt($fresh->due_on),
            ])->save();

            return $this->log('submitted', $submission, $actor, ['unconfirmed_count' => $counts['unconfirmed']]);
        });
    }

    /** Đơn vị tự mở lại để sửa, khi nơi nhận chưa nhận. */
    public function reopen(PeriodSubmission $submission, string $reason, User $actor): void
    {
        $this->assertOwnUnit($actor, $submission->stream, $submission->scope_key);
        $this->sendBack($submission, $reason, $actor, true);
    }

    /** Nơi nhận trả lại; trả được cả phần đã nhận, khi phát hiện sai sau đó. */
    public function return(PeriodSubmission $submission, string $reason, User $actor): void
    {
        $this->assertReviewer($submission, $actor);
        $this->sendBack($submission, $reason, $actor, false);
        $this->notifier->submissionReturned($submission->refresh());
    }

    public function accept(PeriodSubmission $submission, User $actor): void
    {
        $this->assertReviewer($submission, $actor);
        $this->locked($submission->period, function () use ($submission, $actor) {
            $fresh = $this->fresh($submission, Status::Submitted);
            if ($fresh->submitted_by === $actor->id) {
                throw new DomainException('Người nhận phải khác người nộp.');
            }
            $fresh->forceFill(['status' => Status::Accepted, 'accepted_by' => $actor->id, 'accepted_at' => now()])->save();
            $this->log('accepted', $fresh, $actor);
        });
    }

    private function sendBack(PeriodSubmission $submission, string $reason, User $actor, bool $self): void
    {
        if (mb_strlen(trim($reason)) < 5) {
            throw new DomainException('Nêu lý do, ít nhất 5 ký tự.');
        }
        $this->locked($submission->period, function () use ($submission, $reason, $actor, $self) {
            $fresh = $this->fresh($submission, ...($self ? [Status::Submitted] : Status::LOCKING));
            $fresh->forceFill(['status' => Status::Returned, 'returned_by' => $actor->id, 'returned_at' => now(), 'return_reason' => trim($reason), 'is_self_reopened' => $self,
                'accepted_by' => null, 'accepted_at' => null])->save();
            $this->log($self ? 'reopened' : 'returned', $fresh, $actor, ['reason' => trim($reason)]);
        });
    }

    private function fresh(PeriodSubmission $submission, Status ...$allowed): PeriodSubmission
    {
        $fresh = PeriodSubmission::whereKey($submission->id)->lockForUpdate()->firstOrFail();
        if (! in_array($fresh->status, $allowed, true)) {
            throw new DomainException("Phần này đang ở trạng thái \"{$fresh->status->label()}\", không làm được việc này.");
        }

        return $fresh;
    }

    /** Khóa độc quyền dòng kỳ, còn người nhập giữ khóa chia sẻ (PeriodLock), nên không có dòng nào lọt vào giữa lúc đếm và lúc nộp. */
    private function locked(ReportingPeriod $period, Closure $action): mixed
    {
        return DB::transaction(function () use ($period, $action) {
            $fresh = ReportingPeriod::whereKey($period->id)->lockForUpdate()->firstOrFail();
            $fresh->assertEditable();

            return $action($fresh);
        });
    }

    private function row(ReportingPeriod $period, Stream $stream, string $key): ?PeriodSubmission
    {
        return PeriodSubmission::where('period_id', $period->id)->where('stream', $stream)->where('scope_key', $key)->lockForUpdate()->first();
    }

    private function assertOwnUnit(User $user, Stream $stream, string $key): void
    {
        foreach ($this->unitsOf($user) as $unit) {
            if ($unit['stream'] === $stream && $unit['key'] === $key) {
                return;
            }
        }
        throw new DomainException('Bạn không phụ trách phần số liệu này.');
    }

    private function assertReviewer(PeriodSubmission $submission, User $user): void
    {
        if (! $this->reviewable($user)->whereKey($submission->id)->exists()) {
            throw new DomainException('Bạn không phải nơi nhận phần số liệu này.');
        }
    }

    private function holds(User $user, string $permission): bool
    {
        return $user->hasRole('super-admin') || $user->checkPermissionTo($permission);
    }

    private function log(string $action, PeriodSubmission $submission, User $actor, array $context = []): PeriodSubmission
    {
        ActivityLogger::record('reporting', "period_submission.{$action}", $submission,
            ['actor_id' => $actor->id, 'stream' => $submission->stream->value, 'scope_key' => $submission->scope_key, ...$context]);

        return $submission;
    }
}
