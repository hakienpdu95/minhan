<?php

namespace App\Models;

use App\Enums\ExchangeStatus;
use App\Enums\TrainingOrderType;
use App\Models\Concerns\IsExchangeRequest;
use App\Support\RealDataGate;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Modules\Appraisal\Models\AppraisalCycle;
use Modules\GapAnalysis\Models\GapSummary;
use Modules\RoleProfile\Models\JobCategory;

/**
 * Đơn đặt hàng đào tạo. Đơn tuyển dụng dựa trên một nhu cầu đã xác nhận; đơn nâng cao dựa trên một bản tổng hợp khoảng cách đã chốt và không gắn
 * kỳ, nghề hay ngành. Danh tính học viên chỉ nằm ở participants(), không đưa ra trang của cơ sở đào tạo.
 */
class TrainingOrder extends Model
{
    use IsExchangeRequest;

    public const DETAILS = ['organization_id', 'provider_id', 'recruitment_demand_id', 'period_id', 'job_category_id', 'academic_major_id', 'quantity', 'needed_by', 'note', 'order_type', 'gap_summary_id', 'training_offering_id'];

    protected $attributes = ['order_type' => 'recruitment', 'needed_by' => null, 'note' => null, 'trained_quantity' => null, 'period_id' => null, 'gap_summary_id' => null, 'training_offering_id' => null, 'course_name' => null];

    protected function casts(): array
    {
        return ['order_type' => TrainingOrderType::class, 'needed_by' => 'date:Y-m-d', 'trained_quantity' => 'integer', 'is_synthetic' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::saving(function (self $order) {
            if ($order->exists && ! $order->isDirty(['is_synthetic', 'organization_id', 'provider_id', 'gap_summary_id'])) {
                return;
            }
            $synthetic = RealDataGate::organizationsAreSynthetic($order->organization_id, $order->provider_id);
            if ($order->isUpskilling()) {
                RealDataGate::assertAllowed($synthetic && GapSummary::whereKey($order->gap_summary_id)->value('is_synthetic'));
            }
            $order->is_synthetic = $synthetic;
        });
    }

    public function isUpskilling(): bool
    {
        return $this->order_type === TrainingOrderType::Upskilling;
    }

    /** Chỉ tính lúc xem; không lưu thành trạng thái. */
    public function isOverdue(): bool
    {
        return $this->needed_by !== null && $this->needed_by->lt(today()) && in_array($this->status, ExchangeStatus::OPEN, true);
    }

    public function scopeOfType(Builder $query, TrainingOrderType $type): void
    {
        $query->where('training_orders.order_type', $type);
    }

    public function start(): void
    {
        $this->assertStatus(ExchangeStatus::Accepted);
        $this->forceFill(['status' => ExchangeStatus::InProgress])->save();
    }

    public function complete(int $trained): void
    {
        $this->assertStatus(...ExchangeStatus::RUNNING);
        if ($trained < 0 || $trained > $this->quantity) {
            throw new DomainException("Số người đã đào tạo phải từ 0 đến {$this->quantity}.");
        }
        $this->forceFill(['status' => ExchangeStatus::Completed, 'trained_quantity' => $trained, 'completed_at' => now()])->save();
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

    public function gapSummary(): BelongsTo
    {
        return $this->belongsTo(GapSummary::class);
    }

    public function offering(): BelongsTo
    {
        return $this->belongsTo(TrainingOffering::class, 'training_offering_id')->withoutTenant();
    }

    public function lines(): HasMany
    {
        return $this->hasMany(TrainingOrderCompetency::class)->orderBy('competency_label');
    }

    public function participants(): HasMany
    {
        return $this->hasMany(TrainingOrderParticipant::class)->orderBy('id');
    }

    /** Đợt đánh giá lại sau đào tạo. */
    public function cycle(): HasOne
    {
        return $this->hasOne(AppraisalCycle::class);
    }
}
