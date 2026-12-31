<?php

namespace App\Models;

use App\Enums\QualificationLevel;
use App\Enums\ExchangeStatus;
use App\Enums\RecruitmentDemandStatus as Status;
use App\Enums\SubmissionStream;
use App\Models\Concerns\BelongsToReportingPeriod;
use App\Services\JobRequirementHints;
use App\Shared\Tenancy\Models\Organization;
use App\Shared\Tenancy\Traits\BelongsToOrganization;
use DomainException;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Modules\CompetencyFramework\Models\Competency;
use Modules\RoleProfile\Models\JobCategory;

/**
 * Nhu cầu tuyển dụng ("cầu"). Mỗi tổ chức + nghề + xã + kỳ chỉ có một dòng, kể cả khi nhiều nguồn cùng báo.
 * Bị giới hạn theo tổ chức; số liệu toàn tỉnh phải dùng withoutTenant().
 */
class RecruitmentDemand extends Model
{
    use BelongsToOrganization;
    use BelongsToReportingPeriod;
    use HasUuids;

    /** Phần tổ chức khai báo và được sửa khi còn dự kiến. */
    public const DETAILS = ['quantity', 'salary_min', 'salary_max', 'min_qualification_level', 'required_skills', 'needed_by'];

    /** Chặn nhầm đơn vị: gõ 10 (triệu) thay vì 10000000. */
    public const SALARY_FLOOR = 1_000_000;

    protected $fillable = [
        'salary_min', 'salary_max', 'min_qualification_level', 'required_skills', 'needed_by',
        'organization_id', 'job_category_id', 'ward_code', 'period_id', 'quantity', 'data_source_id', 'import_batch_id', 'entered_by',
    ];

    protected $attributes = [
        'status' => Status::Planned->value, 'entered_by' => null, 'salary_min' => null, 'salary_max' => null,
        'min_qualification_level' => null, 'required_skills' => null, 'needed_by' => null, 'ownership_type_code' => null, 'ownership_group' => null,
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'integer', 'status' => Status::class, 'confirmed_at' => 'datetime', 'needed_by' => 'date:Y-m-d',
            'salary_min' => 'integer', 'salary_max' => 'integer', 'min_qualification_level' => QualificationLevel::class,
        ];
    }

    protected static function booted(): void
    {
        static::deleting(fn (self $demand) => $demand->assertUnitOpen());
        static::saving(function (self $demand) {
            // Nộp rồi thì chỉ còn việc xác nhận hoặc bỏ xác nhận của người thẩm định.
            $cancels = $demand->isDirty('status') && in_array(Status::Cancelled->value, [$demand->status->value, $demand->getRawOriginal('status')], true);
            if ($cancels || array_diff(array_keys($demand->getDirty()), ['status', 'confirmed_by', 'confirmed_at']) !== []) {
                $demand->assertUnitOpen();
            }
            if ($demand->isDirty('organization_id')) {
                $type = OwnershipType::whereIn('id', Organization::whereKey($demand->organization_id)->select('ownership_type_id'))->first();
                $demand->forceFill(['ownership_type_code' => $type?->code, 'ownership_group' => $type?->parent_group]);
            }
            if ($demand->quantity < 1) {
                throw new DomainException('Số lượng tuyển phải lớn hơn 0.');
            }
            foreach ([$demand->salary_min, $demand->salary_max] as $salary) {
                if ($salary !== null && ($salary < self::SALARY_FLOOR || $salary > 1_000_000_000)) {
                    throw new DomainException('Mức lương tính bằng đồng/tháng, từ 1.000.000 đến 1.000.000.000.');
                }
            }
            if ($demand->salary_min !== null && $demand->salary_max !== null && $demand->salary_min > $demand->salary_max) {
                throw new DomainException('Lương thấp nhất không được lớn hơn lương cao nhất.');
            }
            if (mb_strlen((string) $demand->required_skills) > 500) {
                throw new DomainException('Yêu cầu kỹ năng tối đa 500 ký tự.');
            }
            if ($demand->needed_by !== null && $demand->isDirty('needed_by')
                && $demand->needed_by->lt(ReportingPeriod::findOrFail($demand->period_id)->starts_on)) {
                throw new DomainException('Thời điểm cần người không được trước ngày đầu kỳ báo cáo.');
            }
            if ($demand->status === Status::Confirmed && $demand->entered_by !== null && $demand->entered_by === $demand->confirmed_by) {
                throw new DomainException('Người xác nhận phải khác người nhập hoặc sửa gần nhất.');
            }
            if ($demand->isDirty('job_category_id')
                && ! JobCategory::whereKey($demand->job_category_id)->whereIn('level_depth', JobCategory::ASSIGNABLE_LEVELS)->exists()) {
                throw new DomainException('Nghề phải ở cấp 4 hoặc cấp 5 của danh mục nghề nghiệp.');
            }
            if ($demand->status === Status::Confirmed && ! $demand->isDirty('status')
                && $demand->isDirty(['organization_id', 'job_category_id', 'ward_code', 'period_id', ...self::DETAILS])) {
                throw new DomainException('Nhu cầu đã xác nhận, phải đưa về dự kiến trước khi sửa.');
            }
        });
    }

    private function assertUnitOpen(): void
    {
        PeriodSubmission::assertOpen($this->period_id, SubmissionStream::Demands, $this->getRawOriginal('organization_id'), $this->organization_id);
    }

    public function confirm(User $user): void
    {
        $this->moveFrom([Status::Planned], Status::Confirmed, ['confirmed_by' => $user->id, 'confirmed_at' => now()]);
    }

    public function cancel(): void
    {
        $this->moveFrom([Status::Planned, Status::Confirmed], Status::Cancelled, ['confirmed_by' => null, 'confirmed_at' => null]);
    }

    public function reopen(): void
    {
        $this->moveFrom([Status::Confirmed, Status::Cancelled], Status::Planned, ['confirmed_by' => null, 'confirmed_at' => null]);
    }

    private function moveFrom(array $allowed, Status $next, array $attributes): void
    {
        if (! in_array($this->status, $allowed, true)) {
            throw new DomainException("Không thể chuyển nhu cầu từ \"{$this->status->label()}\" sang \"{$next->label()}\".");
        }

        // Cơ sở đào tạo đã nhận dạy theo nhu cầu này. Đơn còn chờ thì không giữ: lúc nhận đơn sẽ kiểm tra lại nhu cầu.
        if ($this->status === Status::Confirmed && TrainingOrder::where('recruitment_demand_id', $this->id)->whereIn('status', ExchangeStatus::RUNNING)->exists()) {
            throw new DomainException('Đã có cơ sở nhận đào tạo theo nhu cầu này. Phải hủy đơn đặt hàng trước.');
        }

        $this->forceFill(['status' => $next, ...$attributes])->save();
    }

    /** "từ 12.000.000 đến 18.000.000 đ/tháng", hoặc null khi chưa ghi. */
    public function payRange(): ?string
    {
        $parts = array_filter(['từ' => $this->salary_min, 'đến' => $this->salary_max]);

        return $parts ? implode(' ', array_map(fn ($word, $money) => $word . ' ' . number_format($money, 0, ',', '.'), array_keys($parts), $parts)) . ' đ/tháng' : null;
    }

    /** @return list<string> phần chưa ghi; không bắt buộc, nhưng thiếu thì khó tuyển và khó đặt hàng đào tạo */
    public function missing(): array
    {
        return array_keys(array_filter([
            'mức lương'          => $this->payRange() === null,
            'thời điểm cần người' => $this->needed_by === null,
            'trình độ'           => $this->min_qualification_level === null,
            'năng lực, kỹ năng'  => $this->competencies->isEmpty() && $this->required_skills === null,
        ]));
    }

    public function jobCategory(): BelongsTo
    {
        return $this->belongsTo(JobCategory::class);
    }

    /** Năng lực yêu cầu, lấy từ danh mục của phân hệ Khung năng lực. */
    public function competencies(): BelongsToMany
    {
        return $this->belongsToMany(Competency::class, 'recruitment_demand_competencies', 'demand_id', 'competency_id')
            ->using(UuidPivot::class)->withPivot('min_level')->withTimestamps();
    }

    /**
     * Đổi danh sách năng lực; mức tối thiểu chép từ hồ sơ vị trí của nghề nếu có.
     *
     * @param  list<string>  $ids
     */
    public function syncCompetencies(array $ids): bool
    {
        if (! $this->competenciesDiffer($ids)) {
            return false;
        }
        if ($this->status !== Status::Planned) {
            throw new DomainException('Nhu cầu đã xác nhận, phải đưa về dự kiến trước khi sửa.');
        }
        $this->assertUnitOpen();

        // Năng lực đã gắn từ trước (kể cả bản nháp của dữ liệu mẫu) thì được giữ, cùng mức tối thiểu đang có.
        $current = $this->competencies()->get()->mapWithKeys(fn ($c) => [$c->id => $c->pivot->min_level])->all();
        $hints   = app(JobRequirementHints::class);
        if (array_diff($ids, $hints->competencies($this->organization_id)->modelKeys(), array_keys($current))) {
            throw new DomainException('Năng lực không có trong danh mục đang hiệu lực.');
        }
        $levels = array_column($hints->for(JobCategory::findOrFail($this->job_category_id), $this->organization_id)['competencies'], 'min_level', 'id');
        $this->competencies()->sync(array_combine($ids, array_map(fn ($id) => ['min_level' => $current[$id] ?? $levels[$id] ?? null], $ids)));

        return true;
    }

    /** @param  list<string>  $ids */
    public function competenciesDiffer(array $ids): bool
    {
        $current = $this->exists ? $this->competencies()->pluck('competencies.id')->all() : [];

        return array_diff($ids, $current) !== [] || array_diff($current, $ids) !== [];
    }

    public function ward(): BelongsTo
    {
        return $this->belongsTo(Ward::class, 'ward_code', 'ward_code');
    }

    public function dataSource(): BelongsTo
    {
        return $this->belongsTo(DataSource::class);
    }

    public function importBatch(): BelongsTo
    {
        return $this->belongsTo(ImportBatch::class);
    }

    /** Người nhập hoặc sửa gần nhất. */
    public function enterer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'entered_by');
    }

    public function confirmer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by');
    }
}
