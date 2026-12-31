<?php

namespace Modules\Appraisal\Support;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Appraisal\Models\AppraisalCycle;
use Modules\RoleProfile\Models\RoleProfile;

/** Đợt đang tới bước nào, vướng ở đâu, làm gì tiếp. Danh sách đợt và trang của đợt cùng dùng. Đếm trong CSDL, không nạp từng phiếu: một đợt có thể có hàng nghìn phiếu. */
final class CycleProgress
{
    /** @param  Collection<int, string>  $positions  tên các vị trí được chấm */
    private function __construct(
        private readonly AppraisalCycle $cycle,
        public readonly Collection $positions,
        public readonly int $people,
        /** Phiếu còn tính, không gồm phiếu đã hủy. */
        public readonly int $total,
        public readonly int $completed,
        /** Đã nộp, chờ người quản lý đợt chốt. */
        public readonly int $waiting,
        /** Người chấm chưa nộp, kể cả quá hạn. */
        public readonly int $open,
        public readonly int $overdue,
        public readonly int $voided,
        private readonly ?Carbon $nextDue,
    ) {}

    /** @param  iterable<AppraisalCycle>  $cycles  @return Collection<string, self> theo mã đợt */
    public static function of(iterable $cycles): Collection
    {
        $cycles = collect($cycles)->keyBy('id');
        $tasks  = fn () => DB::table('appraisal_assignments as a')->whereNull('a.deleted_at')->whereIn('a.cycle_id', $cycles->keys());
        // Cùng luật với AppraisalAssignment::isOpen(), isOverdue().
        $open   = "(f.status IS NULL OR f.status = 'draft')";
        $counts = $tasks()->leftJoin('appraisal_forms as f', fn ($join) => $join->on('f.assignment_id', '=', 'a.id')->whereNull('f.deleted_at'))->groupBy('a.cycle_id')
            ->selectRaw("a.cycle_id, COUNT(DISTINCT a.subject_person_id) as people, COUNT(*) as tasks, SUM(COALESCE(f.status = 'voided', 0)) as voided, SUM(COALESCE(f.status = 'completed', 0)) as completed,
                SUM(COALESCE(f.status = 'submitted', 0)) as waiting, SUM({$open}) as open_count, SUM(COALESCE({$open} AND a.due_date < ?, 0)) as overdue, MIN(CASE WHEN {$open} AND a.due_date >= ? THEN a.due_date END) as next_due", [today(), today()])
            ->get()->keyBy('cycle_id');
        $pairs     = $tasks()->distinct()->get(['a.cycle_id', 'a.role_profile_id']);
        $profiles  = RoleProfile::with('jobPosition')->findMany($pairs->pluck('role_profile_id')->unique())->keyBy('id');
        $positions = $pairs->groupBy('cycle_id')->map(fn (Collection $rows) => $rows->map(fn ($row) => $profiles->get($row->role_profile_id)?->positionName())->filter()->unique()->sort()->values());

        return $cycles->map(function (AppraisalCycle $cycle, string $id) use ($counts, $positions) {
            $row = $counts->get($id);

            return new self($cycle, $positions->get($id, collect()), (int) $row?->people, (int) $row?->tasks - (int) $row?->voided, (int) $row?->completed, (int) $row?->waiting,
                (int) $row?->open_count, (int) $row?->overdue, (int) $row?->voided, $row?->next_due === null ? null : Carbon::parse($row->next_due));
        });
    }

    public function isFinished(): bool
    {
        return $this->total > 0 && $this->completed === $this->total;
    }

    /** Việc cần làm ngay, đã xếp ưu tiên. */
    public function next(): string
    {
        return match (true) {
            $this->total === 0 && $this->voided > 0 => 'Mọi phiếu đã hủy, đợt chưa có kết quả. Giao lại hoặc xóa đợt.',
            $this->total === 0                      => 'Chọn người được chấm, người chấm và hạn chấm.',
            $this->waiting > 0                      => "Xem và chốt {$this->waiting} phiếu đã nộp. Chốt rồi mới tính vào Bản sao số." . ($this->overdue ? " Ngoài ra có {$this->overdue} phiếu quá hạn chưa nộp." : ''),
            $this->overdue > 0                      => "Nhắc người chấm nộp {$this->overdue} phiếu đã quá hạn.",
            $this->open > 0                         => "Chờ người chấm nộp {$this->open} phiếu" . ($this->nextDue ? ', hạn gần nhất ' . $this->nextDue->format('d/m/Y') : '') . '.',
            default                                 => 'Đã chốt hết phiếu. Xem ai còn thiếu năng lực nào để lập kế hoạch đào tạo.',
        };
    }

    public function tone(): string
    {
        return match (true) {
            $this->isFinished()                                             => 'success',
            $this->overdue > 0                                              => 'error',
            $this->total === 0 || $this->waiting > 0                        => 'warning',
            default                                                         => 'info',
        };
    }

    /** @return list<array{0: string, 1: string, 2: string}> tên bước, tình trạng (done, now, todo), ghi chú */
    public function steps(int $withResult): array
    {
        $scored = $this->completed + $this->waiting;
        $state  = fn (bool $done, bool $now) => $done ? 'done' : ($now ? 'now' : 'todo');
        $given  = $this->total > 0;

        return [
            ['Giao việc chấm', $state($given, true), $given ? "{$this->people} người, {$this->total} phiếu" : 'Chưa giao ai'],
            ['Chấm và nộp phiếu', $state($given && $this->open === 0, $given), $given ? "Đã nộp {$scored}/{$this->total} phiếu" : 'Chưa có phiếu'],
            ['Chốt phiếu', $state($this->isFinished(), $this->waiting > 0), $given ? "Đã chốt {$this->completed}/{$this->total} phiếu" : 'Chưa có phiếu'],
            ['Kết quả vào Bản sao số', $state($this->isFinished() && $withResult > 0, $withResult > 0), $withResult ? "{$withResult} người có kết quả" : 'Có sau khi chốt phiếu'],
        ];
    }

    /** Còn bao lâu, so theo ngày. */
    public function timeLeft(): string
    {
        $today = today();

        return match (true) {
            $this->isFinished()                                => 'Đã xong',
            $this->cycle->start_date->isAfter($today)          => 'Bắt đầu sau ' . (int) $today->diffInDays($this->cycle->start_date->startOfDay()) . ' ngày',
            $this->cycle->end_date === null                    => 'Không đặt ngày kết thúc',
            $this->cycle->end_date->isBefore($today)           => 'Đã qua ngày kết thúc',
            $this->cycle->end_date->isSameDay($today)          => 'Kết thúc hôm nay',
            default                                            => 'Còn ' . (int) $today->diffInDays($this->cycle->end_date->startOfDay()) . ' ngày',
        };
    }
}
