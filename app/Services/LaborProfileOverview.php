<?php

namespace App\Services;

use App\Enums\EmploymentStatus;
use App\Enums\LaborProfileStatus;
use App\Enums\PermissionEnum;
use App\Enums\QualificationLevel;
use App\Enums\RecruitmentDemandStatus;
use App\Enums\TrainingDataStatus;
use App\Models\LaborProfile;
use App\Models\RecruitmentDemand;
use App\Models\TrainingOffering;
use App\Models\User;
use App\Shared\Tenancy\TenantContext;
use App\Support\AreaScope;
use Illuminate\Database\Eloquent\Collection;

/**
 * Diễn giải một hồ sơ lao động cho trang xem và trang sửa: tóm tắt thành câu, thông tin còn thiếu, thay đổi so với kỳ trước, và số liệu
 * cùng kỳ liên quan tới người đó. Không đụng tới dân tộc, khuyết tật (xem SensitiveLaborDataReader).
 */
class LaborProfileOverview
{
    public const GROUPS = [
        'Việc làm'                => ['employment_status', 'job_category_id', 'formality', 'social_insurance'],
        'Trình độ và nhu cầu học' => ['qualification_level', 'academic_major_id', 'is_skilled_uncertified', 'trade_experience_years', 'digital_skill_level', 'wants_training', 'training_major_id'],
        'Cá nhân'                 => ['birth_year', 'gender', 'ward_code', 'area_type', 'is_grassroots_official'],
    ];

    /** @var Collection<int, LaborProfile> hồ sơ ở các kỳ khác mà người xem được xem, kỳ mới trước */
    public readonly Collection $others;

    public readonly ?LaborProfile $previous;

    public function __construct(public readonly LaborProfile $profile, private readonly User $user, ?string $organizationId)
    {
        $this->others = AreaScope::for($user)->limitLaborProfiles(LaborProfile::visibleTo($organizationId))
            ->where('person_id', $profile->person_id)->whereKeyNot($profile->id)
            ->with(['period', 'jobCategory', 'ward.province', 'academicMajor', 'trainingMajor'])->get()->sortByDesc('period.starts_on')->values();
        $this->previous = $this->others->first(fn (LaborProfile $other) => $other->period->starts_on->lt($profile->period->starts_on));
    }

    public static function label(string $field, ?LaborProfile $profile = null): string
    {
        return match ($field) {
            'employment_status'      => 'Tình trạng việc làm',
            'job_category_id'        => $profile?->employment_status === EmploymentStatus::Unemployed ? 'Nghề đang tìm' : 'Nghề đang làm',
            'formality'              => 'Tính chất công việc',
            'social_insurance'       => 'Bảo hiểm xã hội',
            'qualification_level'    => 'Trình độ chuyên môn cao nhất',
            'academic_major_id'      => 'Ngành ghi trên bằng cấp',
            'digital_skill_level'    => 'Kỹ năng số (tự khai)',
            'wants_training'         => 'Nhu cầu học nghề',
            'training_major_id'      => 'Nghề muốn học',
            'birth_year'             => 'Năm sinh',
            'ward_code'              => 'Nơi ở',
            'is_grassroots_official' => 'Cán bộ cơ sở',
            'gender'                 => 'Giới tính',
            'area_type'              => 'Địa bàn',
            'is_skilled_uncertified' => 'Có tay nghề dù không có bằng cấp',
            'trade_experience_years' => 'Số năm làm nghề (tính tới cuối kỳ)',
        };
    }

    /** Một câu đủ để nhận ra người này đang ở tình trạng nào. */
    public function sentence(): string
    {
        $p    = $this->profile;
        $job  = $p->jobCategory?->name;
        $work = match ($p->employment_status) {
            EmploymentStatus::Employed   => 'đang làm việc' . ($job ? ", nghề {$job}" : ''),
            EmploymentStatus::Unemployed => 'đang thất nghiệp' . ($job ? ", tìm nghề {$job}" : ''),
            EmploymentStatus::Inactive   => 'không tham gia lực lượng lao động',
            null                         => null,
        };
        $first = array_filter([$p->birth_year ? $this->age() . ' tuổi' : null, $p->ward ? "ở {$p->ward->fullName()}" : null, $work]);
        $study = array_filter([
            match ($p->qualification_level) {
                null                                                               => null,
                QualificationLevel::Untrained, QualificationLevel::TrainedUncertified => mb_strtolower($p->qualification_level->label()),
                default                                                            => 'trình độ ' . mb_strtolower($p->qualification_level->label()),
            },
            match ($p->wants_training) {
                true  => 'muốn học nghề' . ($p->trainingMajor ? " {$p->trainingMajor->name}" : ''),
                false => 'không có nhu cầu học nghề',
                null  => null,
            },
        ]);

        return implode(' ', array_map(fn (array $parts) => mb_ucfirst(implode(', ', $parts)) . '.', array_filter([$first, $study])));
    }

    /** @return array<string, list<array{field: string, label: string, value: ?string, before: ?string, notes: list<string>, review: bool}>> */
    public function groups(): array
    {
        return array_map(fn (array $fields) => array_map(fn (string $field) => [
            'field'  => $field,
            'label'  => self::label($field, $this->profile),
            'value'  => self::value($this->profile, $field),
            'before' => $this->before($field),
            'notes'  => $this->notes($field),
            'review' => in_array($field, $this->toReview(), true),
        ], array_values(array_filter($fields, $this->applies(...)))), self::GROUPS);
    }

    /** @return list<string> tên thông tin chưa ghi */
    public function missing(): array
    {
        return $this->labels(fn (string $field) => $this->profile->{$field} === null);
    }

    /** @return list<string> tên thông tin khác kỳ trước */
    public function changed(): array
    {
        return $this->labels(fn (string $field) => $this->before($field) !== null);
    }

    /** @return list<string> thông tin chép từ kỳ trước mà phải hỏi lại; rỗng khi hồ sơ không phải bản chép hoặc đã xác nhận */
    public function toReview(): array
    {
        if ($this->profile->carried_from_id === null || $this->profile->status === LaborProfileStatus::Confirmed) {
            return [];
        }

        return array_values(array_filter(['trade_experience_years', 'is_skilled_uncertified', 'employment_status', 'job_category_id'], $this->applies(...)));
    }

    public function total(): int
    {
        return count($this->fields());
    }

    /** Giá trị kỳ trước, chỉ khi có và khác bây giờ. */
    public function before(string $field): ?string
    {
        if (! $this->previous || $this->previous->{$field} === null || $this->previous->{$field} === $this->profile->{$field}) {
            return null;
        }
        $role = $field === 'job_category_id' && $this->previous->employment_status !== $this->profile->employment_status
            ? ($this->previous->employment_status === EmploymentStatus::Unemployed ? ' (đang tìm)' : ' (đang làm)') : '';

        return self::value($this->previous, $field) . $role;
    }

    private static function value(LaborProfile $profile, string $field): ?string
    {
        $value = $profile->{$field};

        return match (true) {
            $value === null                => null,
            $field === 'job_category_id'   => "{$profile->jobCategory->code} – {$profile->jobCategory->name}",
            $field === 'ward_code'         => $profile->ward?->fullName() ?? $value,
            $field === 'academic_major_id' => "{$profile->academicMajor->code} – {$profile->academicMajor->name}",
            $field === 'training_major_id' => $profile->trainingMajor->optionLabel(),
            is_bool($value)                => $value ? 'Có' : 'Không',
            $value instanceof \BackedEnum  => $value->label(),
            default                        => (string) $value,
        };
    }

    /** Có những thông tin chỉ có nghĩa trong một số trường hợp, đúng như quy tắc khi ghi ở LaborProfile. */
    private function applies(string $field): bool
    {
        return match ($field) {
            'formality'         => $this->profile->employment_status === EmploymentStatus::Employed,
            'job_category_id'   => in_array($this->profile->employment_status, [EmploymentStatus::Employed, EmploymentStatus::Unemployed], true),
            'academic_major_id' => $this->profile->qualification_level?->educationLevel() !== null,
            'training_major_id' => $this->profile->wants_training === true,
            'is_skilled_uncertified' => $this->profile->isUncertified(),
            'area_type'         => $this->profile->ward_code !== null,
            default             => true,
        };
    }

    /** @return list<string> */
    private function fields(): array
    {
        return array_values(array_filter(array_merge(...array_values(self::GROUPS)), $this->applies(...)));
    }

    /** @return list<string> */
    private function labels(callable $test): array
    {
        return array_map(fn (string $field) => self::label($field, $this->profile), array_values(array_filter($this->fields(), $test)));
    }

    private function age(): int
    {
        return $this->profile->period->ends_on->year - $this->profile->birth_year;
    }

    /** @return list<string> */
    private function notes(string $field): array
    {
        return $this->profile->{$field} === null ? [] : array_values(array_filter(match ($field) {
            'birth_year'        => ["{$this->age()} tuổi trong năm {$this->profile->period->ends_on->year}"],
            'job_category_id'   => [$this->requirement(), $this->openings()],
            'training_major_id' => [$this->courses()],
            default             => [],
        }));
    }

    private function requirement(): ?string
    {
        [$need, $has] = [QualificationLevel::minimumForJob($this->profile->jobCategory), $this->profile->qualification_level];
        if ($need === null || $has === null || $need === QualificationLevel::Untrained) {
            return null;
        }
        $rank = fn (QualificationLevel $level) => array_search($level, QualificationLevel::cases(), true);

        return "Nghề này cần từ trình độ {$need->label()} (Quyết định 34/2020): người này " . ($rank($has) >= $rank($need) ? 'đạt' : 'chưa đạt');
    }

    private function openings(): ?string
    {
        if ($this->profile->employment_status !== EmploymentStatus::Unemployed || ! $scope = $this->scope()) {
            return null;
        }
        $people = (int) RecruitmentDemand::withoutTenant()->where('period_id', $this->profile->period_id)
            ->whereIn('status', [RecruitmentDemandStatus::Planned, RecruitmentDemandStatus::Confirmed])
            ->when($scope['id'], fn ($q, $id) => $q->where('organization_id', $id))
            ->whereHas('jobCategory', fn ($q) => $q->where('code', 'like', substr($this->profile->jobCategory->code, 0, 4) . '%'))->sum('quantity');

        return $people ? "{$scope['name']} cần tuyển " . number_format($people, 0, ',', '.') . ' người nghề này trong kỳ' : "{$scope['name']} chưa có nhu cầu tuyển nghề này trong kỳ";
    }

    private function courses(): ?string
    {
        if (! $scope = $this->scope()) {
            return null;
        }
        $row = TrainingOffering::withoutTenant()->where('period_id', $this->profile->period_id)->where('status', TrainingDataStatus::Confirmed)
            ->when($scope['id'], fn ($q, $id) => $q->where('organization_id', $id))->where('academic_major_id', $this->profile->training_major_id)
            ->toBase()->selectRaw('COUNT(DISTINCT organization_id) places, COALESCE(SUM(enrollment_quota), 0) quota')->first();

        return $row->places ? "{$scope['name']} có {$row->places} cơ sở dạy nghề này trong kỳ, chỉ tiêu " . number_format((int) $row->quota, 0, ',', '.') . ' người'
            : "{$scope['name']} chưa có cơ sở nào dạy nghề này trong kỳ";
    }

    /** Cùng phạm vi với bảng Cung – cầu: có quyền thống kê thì toàn tỉnh, không thì tổ chức mình; cán bộ xã không xem. */
    private function scope(): ?array
    {
        if ($this->user->hasRole('super-admin') || $this->user->checkPermissionTo(PermissionEnum::LABOR_STATISTICS->value)) {
            return ['id' => null, 'name' => \App\Support\Wording::scope()];
        }

        return AreaScope::for($this->user)->wardCodes === null && TenantContext::isSet() ? ['id' => TenantContext::getOrganizationId(), 'name' => 'Tổ chức của bạn'] : null;
    }
}
