<?php

namespace App\Models;

use App\Enums\EducationLevel;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class AcademicMajor extends Model
{
    use HasUuids;

    /** Cấp ngành, nghề cụ thể; hai cấp trên chỉ là nhóm. */
    public const ASSIGNABLE_LEVEL = 3;

    protected $fillable = [
        'order_column',
        'code',
        'name',
        'education_level',
        'major_level',
        'effective_info',
        'note',
        'is_active',
    ];

    public function optionLabel(): string
    {
        return "{$this->code} – {$this->name} (" . EducationLevel::from($this->education_level)->label() . ')';
    }
}
