<?php

namespace App\Services;

use App\Enums\CorrectionStatus as Status;
use App\Enums\ReportingPeriodStatus;
use App\Models\PeriodCorrection;
use App\Models\PersonMerge;
use App\Models\ReportingPeriod;
use App\Models\ReportingPeriodSnapshot;
use App\Models\User;
use Closure;
use DomainException;
use Illuminate\Support\Facades\DB;
use Modules\ActivityLog\Core\ActivityLogger;

/** Lập, gửi, trả lại và duyệt đính chính số tổng hợp. Số gốc luôn do hệ thống lấy từ bản đóng băng, người lập không gõ được. */
class PeriodCorrectionWriter
{
    public function __construct(private readonly PeriodNotifier $notifier) {}

    /**
     * @param  list<array{cell: string, value: int, evidence: string}>  $items  cell = "nhóm|mục|số đo"
     * @param  list<string>  $mergeIds  các lần gộp người mà bản này xử lý
     */
    public function create(ReportingPeriod $period, string $reason, ?string $reference, array $items, array $mergeIds, User $actor, string $scopeKey = ReportingPeriodSnapshot::PROVINCE): PeriodCorrection
    {
        return DB::transaction(function () use ($period, $reason, $reference, $items, $mergeIds, $actor, $scopeKey) {
            $period = $this->lockPeriod($period->id);
            $merges = PersonMerge::awaitingCorrection($period->id)->whereIn('id', $mergeIds)->pluck('id')->all();
            $correction = PeriodCorrection::create([
                'period_id' => $period->id, 'number' => (int) PeriodCorrection::where('period_id', $period->id)->max('number') + 1,
                'reason' => $reason, 'reference' => $reference, 'merge_ids' => $merges ?: null, 'created_by' => $actor->id,
            ]);
            $this->fillItems($correction, $scopeKey, $items);

            return $this->log('created', $correction, $actor, ['items' => count($items)]);
        });
    }

    public function update(PeriodCorrection $correction, string $reason, ?string $reference, array $items, User $actor, string $scopeKey = ReportingPeriodSnapshot::PROVINCE): void
    {
        $this->change($correction, [Status::Draft], function (PeriodCorrection $fresh) use ($reason, $reference, $items, $actor, $scopeKey) {
            $this->assertAuthor($fresh, $actor);
            $fresh->update(['reason' => $reason, 'reference' => $reference]);
            $fresh->items()->delete();
            $this->fillItems($fresh, $scopeKey, $items);
            $this->log('updated', $fresh, $actor, ['items' => count($items)]);
        });
    }

    public function delete(PeriodCorrection $correction, User $actor): void
    {
        $this->change($correction, [Status::Draft], function (PeriodCorrection $fresh) use ($actor) {
            $this->assertAuthor($fresh, $actor);
            $fresh->items()->delete();
            $fresh->delete();
            $this->log('deleted', $fresh, $actor);
        });
    }

    public function submit(PeriodCorrection $correction, User $actor): void
    {
        $this->change($correction, [Status::Draft], function (PeriodCorrection $fresh) use ($actor) {
            $this->assertAuthor($fresh, $actor);
            $fresh->update(['status' => Status::Pending, 'submitted_at' => now(), 'returned_reason' => null]);
            $this->log('submitted', $fresh, $actor);
        });
        $this->notifier->correctionSubmitted($correction->refresh());
    }

    public function return(PeriodCorrection $correction, string $reason, User $actor): void
    {
        $this->change($correction, [Status::Pending], function (PeriodCorrection $fresh) use ($reason, $actor) {
            $this->assertOther($fresh, $actor);
            $fresh->update(['status' => Status::Draft, 'submitted_at' => null, 'returned_reason' => $reason]);
            $this->log('returned', $fresh, $actor, ['reason' => $reason]);
        });
        $this->notifier->correctionReturned($correction->refresh());
    }

    public function approve(PeriodCorrection $correction, User $actor): void
    {
        $this->change($correction, [Status::Pending], function (PeriodCorrection $fresh) use ($actor) {
            $this->assertOther($fresh, $actor);
            $fresh->update(['status' => Status::Approved, 'approved_by' => $actor->id, 'approved_at' => now()]);
            $this->log('approved', $fresh, $actor);
        });
        $this->notifier->correctionApproved($correction->refresh());
    }

    private function fillItems(PeriodCorrection $correction, string $scopeKey, array $items): void
    {
        if ($items === []) {
            throw new DomainException('Chọn ít nhất một con số cần đính chính.');
        }
        $snapshot = ReportingPeriodSnapshot::where('period_id', $correction->period_id)->where('scope_key', $scopeKey)->first()
            ?? throw new DomainException('Kỳ này không có số đã lưu để đính chính.');
        $values = $snapshot->values()->get()->keyBy(fn ($v) => "{$v->dimension}|{$v->item_key}|{$v->metric}");
        foreach ($items as $item) {
            $value = $values->get($item['cell']) ?? throw new DomainException('Có con số không nằm trong bản đã công bố.');
            if ($value->value === null) {
                throw new DomainException('Ô đang ẩn vì ít người thì không đính chính được: số gốc cũng chưa từng công bố.');
            }
            if (trim($item['evidence']) === '') {
                throw new DomainException('Mỗi con số phải có căn cứ.');
            }
            if ($item['value'] < 0 || $item['value'] === $value->value) {
                throw new DomainException('Số sau đính chính phải từ 0 trở lên và khác số gốc.');
            }
            $correction->items()->create(['scope_key' => $scopeKey, 'dimension' => $value->dimension, 'item_key' => $value->item_key, 'metric' => $value->metric,
                'original_value' => $value->value, 'corrected_value' => $item['value'], 'evidence_ref' => trim($item['evidence'])]);
        }
    }

    private function change(PeriodCorrection $correction, array $allowed, Closure $apply): void
    {
        DB::transaction(function () use ($correction, $allowed, $apply) {
            $this->lockPeriod($correction->period_id);
            $fresh = PeriodCorrection::whereKey($correction->id)->lockForUpdate()->firstOrFail();
            if (! in_array($fresh->status, $allowed, true)) {
                throw new DomainException("Bản đính chính đang ở trạng thái \"{$fresh->status->label()}\", không làm được việc này.");
            }
            $apply($fresh);
        });
    }

    /** Khóa kỳ để hai bản lập cùng lúc không trùng số thứ tự. */
    private function lockPeriod(string $id): ReportingPeriod
    {
        $period = ReportingPeriod::whereKey($id)->lockForUpdate()->firstOrFail();
        if ($period->status !== ReportingPeriodStatus::Locked) {
            throw new DomainException('Chỉ đính chính kỳ đã chốt. Kỳ đang nhập thì sửa thẳng số liệu.');
        }

        return $period;
    }

    private function assertAuthor(PeriodCorrection $correction, User $actor): void
    {
        $correction->created_by === $actor->id || throw new DomainException('Chỉ người lập sửa, xóa hoặc gửi được bản đính chính này.');
    }

    private function assertOther(PeriodCorrection $correction, User $actor): void
    {
        $correction->created_by !== $actor->id || throw new DomainException('Người duyệt đính chính phải khác người lập.');
    }

    private function log(string $action, PeriodCorrection $correction, User $actor, array $context = []): PeriodCorrection
    {
        ActivityLogger::record('reporting', "period_correction.{$action}", $correction, ['actor_id' => $actor->id, 'number' => $correction->number, ...$context]);

        return $correction;
    }
}
