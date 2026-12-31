<?php

namespace Modules\Appraisal\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Giới hạn một phân công vào đúng các năng lực người đó vừa học. Phân công không có dòng nào thì chấm hết năng lực của vị trí. */
class AppraisalAssignmentCompetency extends Model
{
    use HasUuids;

    protected $fillable = ['assignment_id', 'competency_id'];
}
