<?php

namespace App\Models;

use App\Models\Concerns\Immutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Số tổng hợp đóng băng lúc chốt kỳ. Chỉ SupplyDemandReport::freeze() được tạo. */
class ReportingPeriodSnapshot extends Model
{
    use HasUuids;
    use Immutable;

    public const PROVINCE = 'province';

    protected $guarded = ['id'];

    public function values(): HasMany
    {
        return $this->hasMany(ReportingPeriodSnapshotValue::class, 'snapshot_id');
    }
}
