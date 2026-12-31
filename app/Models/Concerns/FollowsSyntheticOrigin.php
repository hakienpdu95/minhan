<?php

namespace App\Models\Concerns;

use App\Support\RealDataGate;

/** Cờ giả lập luôn suy từ người và đơn vị gốc; giá trị do nơi gọi gán vào bị ghi đè. Người hoặc đơn vị thật thì không lưu được. */
trait FollowsSyntheticOrigin
{
    /** @return array{0: string, 1: string} mã người và mã đơn vị mà dòng này thuộc về */
    abstract protected function syntheticOrigin(): array;

    protected static function bootFollowsSyntheticOrigin(): void
    {
        static::saving(function (self $model) {
            if ($model->exists && ! $model->isDirty(['is_synthetic', 'person_id', 'subject_person_id', 'organization_id', 'cycle_id', 'role_profile_id'])) {
                return;
            }
            $synthetic = RealDataGate::fromOrigin(...$model->syntheticOrigin());
            RealDataGate::assertAllowed($synthetic);
            $model->setAttribute('is_synthetic', $synthetic);
        });
    }
}
