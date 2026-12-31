<?php

namespace App\Services;

use App\Enums\EducationLevel;
use App\Enums\RequirementOutcome as Outcome;
use App\Models\Candidate;
use App\Models\CandidateQualification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Modules\RoleProfile\Enums\RequirementLevel;
use Modules\RoleProfile\Enums\RequirementType;
use Modules\RoleProfile\Models\RoleProfileRequirement;

/**
 * Đối chiếu thông tin ứng viên khai với điều kiện đã xác nhận của vị trí, tính tại ngày dự tuyển.
 * Chỉ nêu từng điều kiện đạt, thiếu hay cần người xem: không cộng điểm, không xếp hạng, không loại ai.
 */
final class CandidateMatcher
{
    public const RELATIONS = [
        'reviews.reviewer:id,name', 'qualifications.academicMajor', 'qualifications.languageCertificate', 'qualifications.jobCategory',
        'roleProfile.requirements.academicMajor', 'roleProfile.requirements.languageCertificate', 'roleProfile.requirements.jobCategory',
    ];

    /** @return Collection<int, array{requirement: RoleProfileRequirement, outcome: Outcome, rows: list<array>}> mỗi phần tử là một điều kiện gốc kèm các điều kiện tương đương */
    public function compare(Candidate $candidate, bool $withFingerprints = false): Collection
    {
        $confirmed = $candidate->roleProfile->requirements->whereNotNull('confirmed_at');

        return $confirmed->where('level', '!=', RequirementLevel::Equivalent)->values()->map(function (RoleProfileRequirement $base) use ($candidate, $confirmed, $withFingerprints) {
            $rows     = $confirmed->where('alternative_of_id', $base->id)->prepend($base)->map(fn ($item) => $this->row($candidate, $item, $withFingerprints))->values();
            $outcomes = $rows->pluck('outcome');

            return ['requirement' => $base, 'rows' => $rows->all(), 'outcome' => match (true) {
                $outcomes->contains(Outcome::Met)    => Outcome::Met,
                $outcomes->contains(Outcome::Review) => Outcome::Review,
                default                              => Outcome::Missing,
            }];
        });
    }

    /** @return array{requirement: RoleProfileRequirement, automatic: Outcome, reason: string, review: ?\App\Models\CandidateReview, stale: bool, outcome: Outcome, fingerprint: ?string} */
    public function row(Candidate $candidate, RoleProfileRequirement $requirement, bool $withFingerprint = true): array
    {
        [$automatic, $reason] = $this->judge($candidate, $requirement);
        $review      = $candidate->reviews->firstWhere('requirement_id', $requirement->id);
        // Tính dấu tốn thời gian: danh sách hàng nghìn người chỉ cần dấu của điều kiện đã có kết luận.
        $fingerprint = $review || $withFingerprint ? $this->fingerprint($candidate, $requirement) : null;
        $stale       = $review !== null && $review->fingerprint !== $fingerprint;

        return compact('requirement', 'automatic', 'reason', 'review', 'stale', 'fingerprint') + ['outcome' => $review && ! $stale ? $review->outcome : $automatic];
    }

    /** @return array{0: Outcome, 1: string} */
    private function judge(Candidate $candidate, RoleProfileRequirement $requirement): array
    {
        $claims = $candidate->qualifications->where('type', $requirement->type);

        return match ($requirement->type) {
            RequirementType::Education   => $this->education($claims->filter(fn ($c) => $c->starts_on === null || $c->starts_on->lte($candidate->applied_on)), $requirement),
            RequirementType::Certificate => $this->certificate($claims, $requirement, $candidate->applied_on),
            RequirementType::Experience  => $this->experience($claims, $requirement, $candidate->applied_on),
            RequirementType::Other       => [Outcome::Review, 'Máy không kiểm tra được điều kiện này. Người xem hỏi ứng viên hoặc xem giấy tờ rồi kết luận.'],
        };
    }

    /** Trình độ và ngành phải nằm trên cùng một bằng. */
    private function education(Collection $degrees, RoleProfileRequirement $requirement): array
    {
        if ($degrees->isEmpty()) {
            return [Outcome::Missing, 'Chưa khai bằng cấp.'];
        }
        $rank   = fn (EducationLevel $level) => array_search($level, EducationLevel::cases(), true);
        $enough = $degrees->filter(fn ($degree) => $rank($degree->education_level) >= $rank($requirement->education_level));
        if ($enough->isEmpty()) {
            return [Outcome::Missing, 'Cao nhất đã khai: ' . $degrees->sortByDesc(fn ($degree) => $rank($degree->education_level))->first()->education_level->label() . '.'];
        }
        if ($requirement->academicMajor === null) {
            return [Outcome::Met, $enough->first()->summary() . '.'];
        }

        $field = $requirement->academicMajor->fieldCode();
        if ($match = $enough->first(fn ($degree) => $degree->academicMajor && str_starts_with($degree->academicMajor->fieldCode(), $field))) {
            return [Outcome::Met, $match->summary() . '.'];
        }
        if ($enough->contains(fn ($degree) => $degree->academicMajor === null)) {
            return [Outcome::Review, 'Đủ trình độ nhưng chưa khai ngành. Khai ngành ghi trên bằng, hoặc xem bằng rồi kết luận.'];
        }
        // Hai số đầu là lĩnh vực đào tạo.
        $near = $enough->first(fn ($degree) => substr($degree->academicMajor->fieldCode(), 0, 2) === substr($field, 0, 2));

        return $near ? [Outcome::Review, "Ngành gần, cùng lĩnh vực: {$near->summary()}. Người xem quyết định có chấp nhận ngành này không."] : [Outcome::Missing, 'Đủ trình độ nhưng khác ngành: ' . $enough->first()->summary() . '.'];
    }

    private function certificate(Collection $claims, RoleProfileRequirement $requirement, Carbon $on): array
    {
        $issued  = $claims->filter(fn ($claim) => $claim->starts_on === null || $claim->starts_on->lte($on));
        $valid   = fn (CandidateQualification $claim) => $claim->ends_on === null || $claim->ends_on->gte($on);
        $plain   = fn (?string $name) => preg_replace('/\s+/u', ' ', mb_strtolower(trim((string) $name)));
        $matches = $issued->filter(fn ($claim) => $requirement->language_certificate_id
            ? $claim->language_certificate_id === $requirement->language_certificate_id
            : $claim->language_certificate_id === null && $plain($claim->name) === $plain($requirement->name));

        if ($match = $matches->first($valid)) {
            return [Outcome::Met, $match->ends_on ? "Còn hạn đến {$match->ends_on->format('d/m/Y')}." : 'Đã khai, không ghi thời hạn.'];
        }
        $language = $requirement->languageCertificate?->language;
        $other    = $issued->filter($valid)->first(fn ($claim) => $language ? $claim->languageCertificate?->language === $language : $claim->language_certificate_id === null);
        if ($other) {
            return [Outcome::Review, "Có chứng chỉ khác: {$other->summary()}. Người xem quyết định có thay thế được không."];
        }

        return $matches->isNotEmpty()
            ? [Outcome::Missing, 'Hết hạn ngày ' . $matches->max('ends_on')->format('d/m/Y') . ', trước ngày dự tuyển.']
            : [Outcome::Missing, 'Chưa khai chứng chỉ này.'];
    }

    private function experience(Collection $claims, RoleProfileRequirement $requirement, Carbon $on): array
    {
        if ($claims->isEmpty()) {
            return [Outcome::Missing, "Chưa khai kinh nghiệm, cần {$requirement->min_months} tháng."];
        }
        $total = $this->months($claims, $on);
        $code  = $requirement->jobCategory?->code;
        $same  = $code === null ? $claims : $claims->filter(fn ($claim) => $claim->jobCategory && str_starts_with($claim->jobCategory->code, $code));
        $done  = $same->count() === $claims->count() ? $total : $this->months($same, $on);

        return match (true) {
            $done >= $requirement->min_months  => [Outcome::Met, "Đã khai {$done} tháng, cần {$requirement->min_months} tháng."],
            $total >= $requirement->min_months => [Outcome::Review, "Tổng {$total} tháng nhưng đúng nghề chỉ {$done} tháng, cần {$requirement->min_months} tháng. Người xem quyết định nghề đã làm có tương đương không."],
            default                            => [Outcome::Missing, "Đã khai {$total} tháng" . ($code && $total !== $done ? ", đúng nghề {$done} tháng" : '') . ", cần {$requirement->min_months} tháng."],
        };
    }

    /** Số tháng tròn; các quãng chồng nhau chỉ tính một lần, quãng chưa kết thúc tính đến ngày dự tuyển. */
    private function months(Collection $claims, Carbon $on): int
    {
        $spans = [];
        foreach ($claims->filter(fn ($claim) => $claim->starts_on->lte($on))->sortBy('starts_on') as $claim) {
            // Ngày kết thúc tính trọn ngày đó.
            $end  = ($claim->ends_on === null || $claim->ends_on->gt($on) ? $on : $claim->ends_on)->copy()->addDay();
            $last = array_key_last($spans);
            if ($last !== null && $claim->starts_on->lte($spans[$last][1])) {
                $spans[$last][1] = $spans[$last][1]->max($end);
            } else {
                $spans[] = [$claim->starts_on->copy(), $end];
            }
        }
        $months = $days = 0;
        foreach ($spans as [$start, $end]) {
            $whole = (int) floor($start->diffInMonths($end));
            $months += $whole;
            $days += (int) $start->copy()->addMonthsNoOverflow($whole)->diffInDays($end);
        }

        return $months + intdiv($days, 30);
    }

    /** Đổi điều kiện, ngày dự tuyển hoặc thông tin khai cùng loại thì kết luận cũ của người xem hết giá trị. */
    private function fingerprint(Candidate $candidate, RoleProfileRequirement $requirement): string
    {
        $claims = $requirement->type === RequirementType::Other ? $candidate->qualifications : $candidate->qualifications->where('type', $requirement->type);

        return sha1(json_encode([
            $requirement->only([...RoleProfileRequirement::CONTENT]), $candidate->applied_on->toDateString(),
            $claims->map(fn ($claim) => json_encode($claim->only(CandidateQualification::CONTENT)))->sort()->values(),
        ]));
    }
}
