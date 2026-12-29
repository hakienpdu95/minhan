<?php

namespace App\Models;

use App\Models\Concerns\Immutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class ReportingPeriodSnapshotValue extends Model
{
    use HasUuids;
    use Immutable;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['value' => 'integer'];
    }
}
