<?php

namespace App\Support;

use App\Enums\RequirementOutcome as Outcome;
use App\Models\Candidate;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Modules\RoleProfile\Enums\RequirementLevel;

/**
 * Ứng viên đang ở đâu so với điều kiện của vị trí, vướng gì, làm gì tiếp. Danh sách và trang ứng viên cùng dùng.
 * Chỉ nêu tình trạng hồ sơ, không xếp hạng và không loại ai; quyết định tuyển thuộc về người có thẩm quyền.
 */
final class CandidateStanding
{
    /** Mỗi ứng viên thuộc đúng một nhóm: tên nhóm, giải thích. Thứ tự này cũng là thứ tự trong danh sách, việc cần làm đứng trước. */
    public const GROUPS = [
        'review'     => ['Cần người xem', 'Có điều kiện bắt buộc máy chưa kết luận được'],
        'undeclared' => ['Chưa khai thông tin', 'Chưa có bằng cấp, chứng chỉ, kinh nghiệm'],
        'missing'    => ['Còn thiếu điều kiện', 'Thiếu ít nhất một điều kiện bắt buộc'],
        'met'        => ['Đủ điều kiện', 'Đạt mọi điều kiện bắt buộc'],
    ];

    public readonly string $group;

    /** Số điều kiện bắt buộc, số đã đạt, còn thiếu, chờ người xem. Điều kiện tương đương tính chung với điều kiện gốc. */
    public readonly int $required;

    public readonly int $met;

    public readonly int $missing;

    public readonly int $review;

    /** Điều kiện vị trí chưa xác nhận nên chưa đối chiếu; phần bắt buộc còn chưa xác nhận thì không thể nói là đủ. */
    public readonly int $unconfirmed;

    /** @param  Collection<int, array{requirement: \Modules\RoleProfile\Models\RoleProfileRequirement, outcome: Outcome, rows: list<array>}>  $conditions  từ CandidateMatcher::compare() */
    public function __construct(public readonly Candidate $candidate, public readonly Collection $conditions)
    {
        $mandatory         = $this->at(RequirementLevel::Mandatory);
        $this->required    = $mandatory->count();
        $this->met         = $mandatory->where('outcome', Outcome::Met)->count();
        $this->missing     = $mandatory->where('outcome', Outcome::Missing)->count();
        $this->review      = $mandatory->where('outcome', Outcome::Review)->count();
        $waiting           = $candidate->roleProfile->requirements->whereNull('confirmed_at');
        $this->unconfirmed = $waiting->count();
        $this->group       = match (true) {
            $this->missing > 0 && $candidate->qualifications->isEmpty() && $candidate->reviews->isEmpty()                                         => 'undeclared',
            $this->missing > 0                                                                                                                      => 'missing',
            $this->review > 0 || $conditions->isEmpty() || $waiting->contains(fn ($need) => $need->level === RequirementLevel::Mandatory) => 'review',
            default                                                                                                                                 => 'met',
        };
    }

    public function at(RequirementLevel $level): Collection
    {
        return $this->conditions->where('requirement.level', $level)->values();
    }

    public function headline(): string
    {
        return match (true) {
            $this->conditions->isEmpty()    => 'Vị trí chưa có điều kiện nào được xác nhận nên chưa đối chiếu được.',
            $this->group === 'undeclared'   => 'Chưa khai bằng cấp, chứng chỉ hay kinh nghiệm nào.',
            $this->group === 'missing'      => "Còn thiếu {$this->missing} trên {$this->required} điều kiện bắt buộc.",
            $this->review > 0               => "Còn {$this->review} trên {$this->required} điều kiện bắt buộc cần người xem kết luận.",
            $this->group === 'review'       => 'Vị trí còn điều kiện bắt buộc chưa xác nhận nên chưa thể nói là đủ.',
            $this->required === 0           => 'Vị trí không đặt điều kiện bắt buộc.',
            default                         => $this->required === 1 ? 'Đạt điều kiện bắt buộc duy nhất của vị trí.' : "Đạt cả {$this->required} điều kiện bắt buộc.",
        };
    }

    public function next(): string
    {
        return match (true) {
            $this->conditions->isEmpty(), $this->group === 'review' && $this->review === 0 => 'Người phụ trách mở hồ sơ vị trí và xác nhận điều kiện đầu vào.',
            $this->group === 'undeclared' => 'Khai thông tin ở cuối trang, hệ thống đối chiếu ngay.',
            $this->group === 'missing'    => 'Nếu ứng viên có giấy tờ chưa khai thì khai thêm.' . ($this->review ? " Còn {$this->review} điều kiện bắt buộc cần người xem." : ''),
            $this->group === 'review'     => 'Đọc lý do ở từng điều kiện, chọn Đạt hoặc Thiếu và ghi căn cứ.',
            default                       => 'Chuyển người có thẩm quyền quyết định. Hệ thống không tự quyết định tuyển.',
        };
    }

    public function tone(): string
    {
        return ['review' => 'warning', 'undeclared' => 'info', 'missing' => 'error', 'met' => 'success'][$this->group];
    }

    /** Điều kiện bắt buộc đang vướng, mỗi dòng một câu. @return Collection<int, string> */
    public function obstacles(): Collection
    {
        return $this->at(RequirementLevel::Mandatory)->where('outcome', '!=', Outcome::Met)->sortBy(fn (array $c) => $c['outcome'] === Outcome::Review ? 0 : 1)
            ->map(fn (array $c) => "{$c['outcome']->label()}: " . Str::limit($c['requirement']->summary(), 90))->values();
    }

    /** @return list<array{string, string, string}> cho x-work-steps */
    public function steps(): array
    {
        $claims  = $this->candidate->qualifications->count();
        $waiting = $this->conditions->where('outcome', Outcome::Review)->count();
        $checked = $this->conditions->count();

        return [
            ['Khai thông tin', $claims ? 'done' : 'now', $claims ? "Đã khai {$claims} mục" : 'Chưa khai gì'],
            ['Máy đối chiếu', $checked ? 'done' : 'todo', $checked ? "{$checked} điều kiện của vị trí" : 'Chờ xác nhận điều kiện'],
            ['Người xem kết luận', $waiting ? 'now' : ($checked ? 'done' : 'todo'), $waiting ? "Còn {$waiting} điều kiện" . match ($this->review) { 0 => ', không bắt buộc', $waiting => '', default => ", {$this->review} bắt buộc" } : ($checked ? 'Không còn điều kiện nào chờ' : 'Chưa đến')],
            ['Kết quả', ['met' => 'done', 'missing' => 'fail'][$this->group] ?? 'todo', $this->group === 'met' ? 'Đủ điều kiện, chờ quyết định' : "Đạt {$this->met}/{$this->required} bắt buộc"],
        ];
    }
}
