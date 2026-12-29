<?php

namespace App\Models;

use App\Enums\RecruitmentDemandStatus as Status;
use App\Models\Concerns\BelongsToReportingPeriod;
use App\Shared\Tenancy\Traits\BelongsToOrganization;
use DomainException;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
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

    protected $fillable = [
        'organization_id', 'job_category_id', 'ward_code', 'period_id', 'quantity', 'data_source_id', 'import_batch_id', 'entered_by',
    ];

    protected $attributes = ['status' => Status::Planned->value, 'entered_by' => null];

    protected function casts(): array
    {
        return ['quantity' => 'integer', 'status' => Status::class, 'confirmed_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::saving(function (self $demand) {
            if ($demand->quantity < 1) {
                throw new DomainException('Số lượng tuyển phải lớn hơn 0.');
            }
            if ($demand->status === Status::Confirmed && $demand->entered_by !== null && $demand->entered_by === $demand->confirmed_by) {
                throw new DomainException('Người xác nhận phải khác người nhập hoặc sửa số lượng gần nhất.');
            }
            if ($demand->isDirty('job_category_id')
                && ! JobCategory::whereKey($demand->job_category_id)->whereIn('level_depth', JobCategory::ASSIGNABLE_LEVELS)->exists()) {
                throw new DomainException('Nghề phải ở cấp 4 hoặc cấp 5 của danh mục nghề nghiệp.');
            }
            if ($demand->status === Status::Confirmed && ! $demand->isDirty('status')
                && $demand->isDirty(['organization_id', 'job_category_id', 'ward_code', 'period_id', 'quantity'])) {
                throw new DomainException('Nhu cầu đã xác nhận, phải đưa về dự kiến trước khi sửa.');
            }
        });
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

        $this->forceFill(['status' => $next, ...$attributes])->save();
    }

    public function jobCategory(): BelongsTo
    {
        return $this->belongsTo(JobCategory::class);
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

    public function confirmer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by');
    }
}
