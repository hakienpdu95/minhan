<?php

namespace App\Models\Concerns;

use App\Enums\SubmissionStream;
use App\Enums\TrainingDataStatus as Status;
use App\Models\AcademicMajor;
use App\Models\DataSource;
use App\Models\ImportBatch;
use App\Models\PeriodSubmission;
use App\Models\User;
use App\Shared\Tenancy\Traits\BelongsToOrganization;
use DomainException;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Phần chung của số liệu do cơ sở đào tạo khai theo kỳ. */
trait IsTrainingData
{
    use BelongsToOrganization;
    use BelongsToReportingPeriod;
    use HasUuids;
    use ValidatesMajors;

    protected static function bootIsTrainingData(): void
    {
        static::saving(function (self $record) {
            // Nộp rồi thì chỉ còn việc xác nhận hoặc mở lại của Sở.
            if (array_diff(array_keys($record->getDirty()), ['status', 'confirmed_by', 'confirmed_at']) !== []) {
                $record->assertUnitOpen();
            }
            if ($record->status !== Status::Confirmed) {
                return;
            }
            if ($record->entered_by !== null && $record->entered_by === $record->confirmed_by) {
                throw new DomainException('Người xác nhận phải khác người nhập hoặc sửa gần nhất.');
            }
            if (! $record->isDirty('status') && $record->isDirty(['organization_id', 'period_id', 'academic_major_id', ...self::DETAILS])) {
                throw new DomainException('Số liệu đã xác nhận, ' . \App\Support\Wording::reviewer() . ' phải mở lại trước khi sửa.');
            }
        });
        static::deleting(function (self $record) {
            $record->assertUnitOpen();
            if ($record->status === Status::Confirmed) {
                throw new DomainException('Số liệu đã xác nhận, ' . \App\Support\Wording::reviewer() . ' phải mở lại trước khi xóa.');
            }
        });
    }

    protected function initializeIsTrainingData(): void
    {
        $this->attributes += ['status' => Status::Pending->value, 'confirmed_by' => null, 'confirmed_at' => null];
        $this->mergeCasts(['status' => Status::class, 'confirmed_at' => 'datetime']);
    }

    private function assertUnitOpen(): void
    {
        PeriodSubmission::assertOpen($this->period_id, SubmissionStream::Training, $this->getRawOriginal('organization_id'), $this->organization_id);
    }

    public function confirm(User $user): void
    {
        $this->move(Status::Pending, Status::Confirmed, ['confirmed_by' => $user->id, 'confirmed_at' => now()]);
    }

    public function reopen(): void
    {
        $this->move(Status::Confirmed, Status::Pending, ['confirmed_by' => null, 'confirmed_at' => null]);
    }

    private function move(Status $from, Status $to, array $attributes): void
    {
        if ($this->status !== $from) {
            throw new DomainException("Dòng này đang ở trạng thái \"{$this->status->label()}\", không chuyển được sang \"{$to->label()}\".");
        }
        $this->forceFill(['status' => $to, ...$attributes])->save();
    }

    /** Người nhập hoặc sửa gần nhất. */
    public function enterer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'entered_by');
    }

    public function importBatch(): BelongsTo
    {
        return $this->belongsTo(ImportBatch::class);
    }

    public function confirmer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by');
    }

    /** Số nguyên từ 0 đến 999.999, hoặc null nếu chưa có số liệu. */
    private function assertCounts(array $columns): void
    {
        foreach ($columns as $column => $label) {
            if ($this->{$column} !== null && ($this->{$column} < 0 || $this->{$column} > 999_999)) {
                throw new DomainException("{$label} phải từ 0 đến 999.999.");
            }
        }
    }

    public function academicMajor(): BelongsTo
    {
        return $this->belongsTo(AcademicMajor::class);
    }

    public function dataSource(): BelongsTo
    {
        return $this->belongsTo(DataSource::class);
    }
}
