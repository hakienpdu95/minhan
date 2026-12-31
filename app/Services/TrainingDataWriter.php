<?php

namespace App\Services;

use App\Models\DataSource;
use App\Models\ReportingPeriod;
use App\Models\TrainingEquipment;
use App\Models\TrainingOffering;
use App\Models\TrainingOfferingCompetency;
use App\Models\TrainingOrder;
use App\Models\User;
use Closure;
use DomainException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\ActivityLog\Core\ActivityLogger;
use Modules\CompetencyFramework\Enums\CompetencyFrameworkStatus;
use Modules\CompetencyFramework\Models\CompetencyFramework;

/** Lối ghi dữ liệu đào tạo từ giao diện: khóa kỳ, khóa dòng, ghi nhật ký. */
class TrainingDataWriter
{
    /** Nguồn gắn cho số do tổ chức tự nhập. */
    private const MANUAL_SOURCE = 'DOANH-NGHIEP';

    /** @param  class-string<TrainingOffering|TrainingEquipment>  $model */
    public function create(string $model, string $organizationId, string $periodId, array $data, User $actor): TrainingOffering|TrainingEquipment
    {
        return $this->write($periodId, function () use ($model, $organizationId, $periodId, $data, $actor) {
            $record = $model::create([
                ...$data, 'organization_id' => $organizationId, 'period_id' => $periodId,
                'data_source_id' => $this->manualSource(), 'entered_by' => $actor->id,
            ]);
            $this->log('created', $record, $actor);

            return $record;
        });
    }

    public function update(TrainingOffering|TrainingEquipment $record, array $details, User $actor): void
    {
        $this->write($record->period_id, function () use ($record, $details, $actor) {
            $fresh = $this->lock($record)->fill($details);
            if (! $fresh->isDirty()) {
                return;
            }
            $fields = implode(',', array_keys($fresh->getDirty()));
            // Đã sửa tay thì không còn là số liệu của file nạp.
            $fresh->fill(['data_source_id' => $this->manualSource(), 'import_batch_id' => null, 'entered_by' => $actor->id])->save();
            $this->log('updated', $fresh, $actor, ['fields' => $fields]);
        });
    }

    public function delete(TrainingOffering|TrainingEquipment $record, User $actor): void
    {
        $this->write($record->period_id, function () use ($record, $actor) {
            $fresh = $this->lock($record);
            if ($fresh instanceof TrainingOffering && TrainingOrder::where('training_offering_id', $fresh->id)->exists()) {
                throw new DomainException('Đã có đơn đào tạo đặt theo khóa này nên không xóa được.');
            }
            $fresh->delete();
            $this->log('deleted', $fresh, $actor);
        });
    }

    /** Bộ chuẩn chọn được cho khóa: của các khung đang hiệu lực mà cơ sở dùng được. @return Collection<int, CompetencyFramework> */
    public function standards(TrainingOffering $offering): Collection
    {
        return CompetencyFramework::usableBy($offering->organization_id)->where('status', CompetencyFrameworkStatus::Active)->orderBy('code')->get()
            ->each(fn (CompetencyFramework $framework) => $framework->setRelation('taught', $framework->competencyVersions()->get()->pluck('competency')->filter()->sortBy('code')->values()));
    }

    public function addCompetency(TrainingOffering $offering, string $frameworkId, string $competencyId, int $entry, int $exit, User $actor): void
    {
        $framework = $this->standards($offering)->firstWhere('id', $frameworkId);
        if ($framework?->taught->contains('id', $competencyId) !== true) {
            throw new DomainException('Năng lực này không nằm trong khung đang hiệu lực mà cơ sở dùng được.');
        }
        $this->write($offering->period_id, function () use ($offering, $frameworkId, $competencyId, $entry, $exit, $actor) {
            $fresh = $this->lock($offering);
            TrainingOfferingCompetency::create(['training_offering_id' => $fresh->id, 'framework_version_id' => $frameworkId, 'competency_id' => $competencyId, 'entry_level' => $entry, 'exit_level' => $exit]);
            $this->log('competency_added', $fresh, $actor, ['competency_id' => $competencyId, 'entry_level' => $entry, 'exit_level' => $exit]);
        }, 'Khóa đã khai năng lực này. Xóa dòng cũ rồi thêm lại.');
    }

    public function removeCompetency(TrainingOffering $offering, string $id, User $actor): void
    {
        $this->write($offering->period_id, function () use ($offering, $id, $actor) {
            $row = $this->lock($offering)->competencies()->findOrFail($id);
            $row->delete();
            $this->log('competency_removed', $offering, $actor, $row->only(['competency_id', 'entry_level', 'exit_level']));
        });
    }

    public function confirm(TrainingOffering|TrainingEquipment $record, User $actor): void
    {
        $this->write($record->period_id, function () use ($record, $actor) {
            $fresh = $this->lock($record);
            $fresh->confirm($actor);
            $this->log('confirmed', $fresh, $actor);
        });
    }

    public function reopen(TrainingOffering|TrainingEquipment $record, User $actor): void
    {
        $this->write($record->period_id, function () use ($record, $actor) {
            $fresh = $this->lock($record);
            $fresh->reopen();
            $this->log('reopened', $fresh, $actor);
        });
    }

    private function write(string $periodId, Closure $action, string $duplicate = 'Ngành hoặc thiết bị này đã có trong kỳ. Hãy sửa dòng đó.'): mixed
    {
        try {
            return DB::transaction(function () use ($periodId, $action) {
                ReportingPeriod::whereKey($periodId)->lockForUpdate()->firstOrFail()->assertEditable();

                return $action();
            });
        } catch (UniqueConstraintViolationException) {
            throw new DomainException($duplicate);
        }
    }

    private function lock(TrainingOffering|TrainingEquipment $record): TrainingOffering|TrainingEquipment
    {
        return $record::withoutTenant()->whereKey($record->id)->lockForUpdate()->firstOrFail();
    }

    private function manualSource(): string
    {
        return DataSource::where('code', self::MANUAL_SOURCE)->value('id')
            ?? throw new DomainException('Thiếu danh mục nguồn dữ liệu. Hãy chạy ReferenceDataSeeder.');
    }

    /** Ghi cả số liệu, vì dòng đã xóa thì nhật ký là nơi duy nhất còn lại. */
    private function log(string $action, TrainingOffering|TrainingEquipment $record, User $actor, array $context = []): void
    {
        ActivityLogger::record('reporting', $record->getTable() . ".{$action}", $record,
            ['actor_id' => $actor->id, ...array_filter($record->only(['academic_major_id', ...$record::DETAILS]), fn ($v) => $v !== null), ...$context]);
    }
}
