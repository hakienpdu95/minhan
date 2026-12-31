<?php

namespace Modules\Appraisal\Support;

use Illuminate\Support\Collection;
use Modules\Appraisal\Enums\AppraisalFormStatus as Status;
use Modules\Appraisal\Models\AppraisalForm;
use Modules\Appraisal\Services\CompetencyScorer;

/** Phiếu đang ở đâu, ai làm gì tiếp, và phiếu có tính vào Bản sao số không. */
final class FormStanding
{
    public readonly string $headline;

    public readonly ?string $next;

    public readonly string $tone;

    /** Số năng lực phải chấm mới nộp được, và số đã chấm trong đó. */
    public readonly int $required;

    public readonly int $scored;

    public readonly bool $readyToSubmit;

    /** Phần của nguồn chấm này khi đủ các nguồn; null là khung chưa có quy tắc dùng được. */
    public readonly ?float $share;

    /** @param  Collection<int, array>  $checklist  kết quả của ListAssignmentCriteriaHandler */
    public function __construct(private readonly AppraisalForm $form, Collection $checklist, bool $scoped, bool $canScore, bool $canManage)
    {
        $needs                = $checklist->pluck('role_profile_competency')->filter(fn ($need) => $scoped || $need->is_mandatory);
        $done                 = $form->criterionResults->pluck('competency_id');
        $this->required       = $needs->count();
        $this->scored         = $needs->filter(fn ($need) => $done->contains($need->competency_id))->count();
        $this->readyToSubmit  = $this->scored === $this->required;
        $this->share          = self::shareOf($form);

        $assignment = $form->assignment;
        $assessor   = $assignment->assessor->full_name;
        $due        = $assignment->due_date?->format('d/m/Y');
        $upcoming   = $needs->first(fn ($need) => ! $done->contains($need->competency_id));

        [$this->headline, $this->next, $this->tone] = match ($form->status) {
            Status::Draft => [
                $assignment->isOverdue() ? "Quá hạn từ {$due}, đã chấm {$this->scored}/{$this->required} năng lực" : "Đã chấm {$this->scored}/{$this->required} năng lực" . ($due ? ", hạn nộp {$due}" : ''),
                match (true) {
                    ! $canScore          => "Chờ {$assessor} chấm và nộp phiếu.",
                    $this->readyToSubmit => 'Đã chấm đủ. Xem lại rồi nộp phiếu, nộp rồi thì không sửa được.',
                    default              => 'Chấm "' . ($upcoming->competency?->name ?? $upcoming->competency_label) . '".',
                },
                $assignment->isOverdue() ? 'error' : 'warning',
            ],
            Status::Submitted => ['Đã nộp, chờ chốt', $canManage ? 'Xem lại từng năng lực bên dưới rồi chốt. Chưa đồng ý thì hủy phiếu và giao chấm lại.' : 'Chờ quản lý đợt đánh giá chốt phiếu.', 'warning'],
            Status::Completed => $this->share === 0.0
                ? ['Đã chốt, chỉ để tham khảo', 'Kết quả tự đánh giá không tự ra cấp độ. Chờ quản lý hoặc chuyên gia chấm, nếu chưa có.', 'info']
                : ['Đã chốt, đã tính vào Bản sao số', null, 'success'],
            Status::Voided => ['Đã hủy, không tính vào kết quả', $canManage ? 'Muốn chấm lại thì giao lại trong trang của đợt.' : null, 'error'],
        };
    }

    /** @return list<array{0: string, 1: string, 2: string}> tên bước, tình trạng (done, now, todo, fail), ghi chú */
    public function steps(): array
    {
        $status = $this->form->status;
        $sent   = in_array($status, [Status::Submitted, Status::Completed], true);
        $closed = $status === Status::Completed;
        $void   = $status === Status::Voided;

        return [
            ['Chấm từng năng lực', $this->readyToSubmit ? 'done' : ($void ? 'fail' : 'now'), "{$this->scored}/{$this->required} năng lực"],
            ['Nộp phiếu', $sent ? 'done' : ($void ? 'fail' : ($this->readyToSubmit ? 'now' : 'todo')), $this->form->submitted_at?->format('d/m/Y') ?? 'Chưa nộp'],
            ['Chốt phiếu', $closed ? 'done' : ($void ? 'fail' : ($sent ? 'now' : 'todo')), $void ? 'Phiếu đã hủy' : ($closed ? 'Đã chốt' : 'Quản lý đợt chốt')],
            ['Tính vào Bản sao số', $closed && $this->share !== 0.0 ? 'done' : ($void ? 'fail' : 'todo'), $this->share === 0.0 ? 'Không tính, chỉ tham khảo' : ($closed ? 'Đã tính' : ($void ? 'Không tính' : 'Sau khi chốt'))],
        ];
    }

    public function effect(): string
    {
        return match (true) {
            $this->share === null => 'Khung chưa có quy tắc tính điểm',
            $this->share === 0.0  => 'Chỉ để tham khảo, không tính',
            default               => 'Chiếm ' . round($this->share * 100) . '% khi đủ các nguồn chấm',
        };
    }

    private static function shareOf(AppraisalForm $form): ?float
    {
        try {
            return (float) app(CompetencyScorer::class)->sourceShares($form->framework_version_id)[$form->assignment->assessment_method->value];
        } catch (\DomainException) {
            return null;
        }
    }
}
