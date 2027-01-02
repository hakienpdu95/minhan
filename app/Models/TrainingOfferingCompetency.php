<?php

namespace App\Models;

use App\Enums\TrainingDataStatus;
use App\Shared\Tenancy\Models\Organization;
use DomainException;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\CompetencyFramework\Models\Competency;
use Modules\CompetencyFramework\Models\CompetencyFramework;

/** Năng lực mà một khóa học đào tạo, theo một phiên bản khung cụ thể. Là phần khai của khóa học, nên khóa cùng lúc với dòng khóa học. */
class TrainingOfferingCompetency extends Model
{
    use HasUuids;

    protected $fillable = ['training_offering_id', 'framework_version_id', 'competency_id', 'entry_level', 'exit_level'];

    protected function casts(): array
    {
        return ['entry_level' => 'integer', 'exit_level' => 'integer', 'is_synthetic' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::saving(function (self $row) {
            if ($row->entry_level >= $row->exit_level) {
                throw new DomainException('Cấp đầu vào phải thấp hơn cấp đầu ra.');
            }
            $offering = $row->assertOfferingOpen();
            $row->is_synthetic = (bool) Organization::whereKey($offering->organization_id)->value('is_synthetic');
        });
        static::deleting(fn (self $row) => $row->assertOfferingOpen() && true);
    }

    private function assertOfferingOpen(): TrainingOffering
    {
        $offering = TrainingOffering::withoutTenant()->findOrFail($this->training_offering_id);
        if ($offering->status !== TrainingDataStatus::Pending) {
            throw new DomainException('Số liệu đã xác nhận, ' . \App\Support\Wording::reviewer() . ' phải mở lại trước khi sửa.');
        }

        return $offering;
    }

    /** Khóa bao trọn quãng cần học: nhận người ở cấp bắt đầu và dạy tới cấp cần đạt. */
    public function covers(int $from, int $to): bool
    {
        return $this->entry_level <= $from && $this->exit_level >= $to;
    }

    public function framework(): BelongsTo
    {
        return $this->belongsTo(CompetencyFramework::class, 'framework_version_id');
    }

    public function competency(): BelongsTo
    {
        return $this->belongsTo(Competency::class);
    }
}
