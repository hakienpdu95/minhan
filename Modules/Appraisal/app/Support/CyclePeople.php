<?php

namespace Modules\Appraisal\Support;

use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Modules\Appraisal\Enums\AppraisalFormStatus as Status;
use Modules\Appraisal\Models\AppraisalAssignment;
use Modules\Appraisal\Models\AppraisalCycle;

/** Từng người của một đợt, mỗi người một nhóm: còn việc thì theo việc, xong thì theo kết quả. Thứ tự nhóm là thứ tự cần xử lý. */
final class CyclePeople
{
    public const GROUPS = [
        'waiting' => 'Chờ chốt',
        'overdue' => 'Quá hạn nộp',
        'open'    => 'Chưa nộp',
        'gap'     => 'Còn thiếu',
        'unclear' => 'Chưa kết luận',
        'met'     => 'Đạt yêu cầu',
        'none'    => 'Không có kết quả',
    ];

    /**
     * @param  array<string, object>  $results  của CycleResults::byPerson()
     * @param  list<string>  $consented  người còn đồng ý
     * @return Collection<int, object{id: string, name: ?string, position: ?string, tasks: Collection, agreed: bool, closed: bool, result: ?object, group: string}> name null = học viên đã rút đồng ý, không được nêu tên
     */
    public static function of(AppraisalCycle $cycle, array $results, array $consented): Collection
    {
        $rank = array_flip(array_keys(self::GROUPS));

        return $cycle->assignments->groupBy('subject_person_id')->map(function (Collection $tasks, string $id) use ($cycle, $results, $consented) {
            $agreed = in_array($id, $consented, true);
            $closed = $tasks->contains(fn (AppraisalAssignment $task) => $task->form?->status === Status::Completed);
            $result = $agreed ? $results[$id] ?? null : null;

            return (object) [
                'id' => $id, 'name' => $cycle->training_order_id && ! $agreed ? null : $tasks[0]->subject->full_name, 'position' => $tasks[0]->roleProfile?->positionName(),
                'tasks' => $tasks, 'agreed' => $agreed, 'closed' => $closed, 'result' => $result,
                'group' => match (true) {
                    $tasks->contains(fn (AppraisalAssignment $task) => $task->form?->status === Status::Submitted) => 'waiting',
                    $tasks->contains->isOverdue()  => 'overdue',
                    $tasks->contains->isOpen()     => 'open',
                    $closed && $result !== null    => $result->group,
                    default                        => 'none',
                },
            ];
        })->sortBy(fn (object $person) => [$rank[$person->group], $person->name ?? ''])->values();
    }

    /** Tình trạng của một người, cũng là việc cần làm tiếp. */
    public static function standing(object $person): string
    {
        $late = $person->group === 'overdue';
        $who  = fn () => $person->tasks->filter(fn (AppraisalAssignment $task) => $late ? $task->isOverdue() : $task->isOpen())->map(fn (AppraisalAssignment $task) => $task->assessor->full_name)->unique()->join(', ');

        return match ($person->group) {
            'waiting' => 'Xem và chốt ' . $person->tasks->where('form.status', Status::Submitted)->count() . ' phiếu đã nộp.',
            'overdue' => "Nhắc {$who()} nộp phiếu đã quá hạn.",
            'open'    => "Chờ {$who()} nộp phiếu.",
            'gap'     => "Còn thiếu {$person->result->gaps->count()} năng lực bắt buộc của vị trí.",
            'unclear' => $person->result->unclear->isEmpty() ? 'Có kết quả, chưa có yêu cầu của vị trí để so.' : "{$person->result->unclear->count()} năng lực chưa kết luận được.",
            'met'     => 'Đáp ứng đủ năng lực bắt buộc của vị trí.',
            default   => $person->closed ? 'Mới có phiếu tự đánh giá. Giao thêm quản lý hoặc chuyên gia chấm.' : 'Phiếu đã hủy, chưa có kết quả. Giao lại trong trang của đợt.',
        };
    }

    /** Người đã ẩn tên thì không tìm ra được. */
    public static function matches(object $person, string $term): bool
    {
        return $person->name !== null && Str::contains(Str::lower("{$person->name} {$person->position}"), Str::lower(trim($term)));
    }
}
