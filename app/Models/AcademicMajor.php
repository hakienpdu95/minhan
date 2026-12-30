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

    /** Mã ngành bỏ chữ số trình độ, để so ngành giữa các trình độ: 7380101, 8380101 → 380101. */
    public function fieldCode(): string
    {
        return in_array(EducationLevel::from($this->education_level), [EducationLevel::Bachelor, EducationLevel::Master, EducationLevel::Doctorate], true) ? substr($this->code, 1) : $this->code;
    }

    /** Tên ngành khi dùng làm điều kiện: nhóm ngành thì gồm mọi ngành trong nhóm. */
    public function scopeLabel(): string
    {
        return ($this->major_level < self::ASSIGNABLE_LEVEL ? 'nhóm ngành ' : 'ngành ') . $this->name;
    }

    public function levelLabel(): string
    {
        return EducationLevel::from($this->education_level)->label();
    }

    public function optionLabel(): string
    {
        return "{$this->code} – {$this->name} ({$this->levelLabel()})";
    }
}
