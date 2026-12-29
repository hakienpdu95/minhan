<?php

namespace App\Models;

use App\Enums\ExchangeStatus;
use App\Models\Concerns\IsExchangeRequest;
use DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\RoleProfile\Models\JobCategory;

/** Doanh nghiệp đặt cơ sở đào tạo (provider_id) dạy một số người cho một nhu cầu tuyển dụng đã xác nhận. Không gắn với người lao động cụ thể. */
class TrainingOrder extends Model
{
    use IsExchangeRequest;

    public const DETAILS = ['organization_id', 'provider_id', 'recruitment_demand_id', 'period_id', 'job_category_id', 'academic_major_id', 'quantity', 'needed_by', 'note'];

    protected $attributes = ['needed_by' => null, 'note' => null, 'trained_quantity' => null];

    protected function casts(): array
    {
        return ['needed_by' => 'date:Y-m-d', 'trained_quantity' => 'integer'];
    }

    public function complete(int $trained): void
    {
        $this->assertStatus(ExchangeStatus::Accepted);
        if ($trained < 0 || $trained > $this->quantity) {
            throw new DomainException("Số người đã đào tạo phải từ 0 đến {$this->quantity}.");
        }
        $this->forceFill(['status' => ExchangeStatus::Completed, 'trained_quantity' => $trained])->save();
    }

    /** Nhu cầu của tổ chức khác, nên bỏ giới hạn theo tổ chức. */
    public function demand(): BelongsTo
    {
        return $this->belongsTo(RecruitmentDemand::class, 'recruitment_demand_id')->withoutTenant();
    }

    public function period(): BelongsTo
    {
        return $this->belongsTo(ReportingPeriod::class);
    }

    public function jobCategory(): BelongsTo
    {
        return $this->belongsTo(JobCategory::class);
    }

    public function academicMajor(): BelongsTo
    {
        return $this->belongsTo(AcademicMajor::class);
    }
}
