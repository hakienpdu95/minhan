<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Chỉ mục duy nhất cũ tính cả phân công đã xóa mềm, nên xóa rồi giao lại đúng người đó bị lỗi. Nay chỉ xét phân công còn hiệu lực.
 * Thêm chỉ mục tìm phiếu theo phân công: thiếu nó thì mỗi lần mở danh sách đợt phải quét cả bảng phiếu.
 * Đồng thời tính lại trạng thái các đợt có từ trước khi trạng thái được suy từ phiếu.
 */
return new class extends Migration
{
    private const COLUMNS = ['cycle_id', 'subject_person_id', 'assessor_person_id', 'assessment_method'];

    public function up(): void
    {
        if (! Schema::hasColumn('appraisal_assignments', 'is_current')) {
            Schema::table('appraisal_assignments', function (Blueprint $table) {
                $table->boolean('is_current')->nullable()->virtualAs('IF(deleted_at IS NULL, 1, NULL)')->comment('1 khi chưa xóa, trống khi đã xóa');
                $table->unique([...self::COLUMNS, 'is_current'], 'appraisal_assignments_current_unique');
                $table->dropUnique('appraisal_assignments_unique');
            });
        }

        if (! Schema::hasIndex('appraisal_forms', ['assignment_id'])) {
            Schema::table('appraisal_forms', fn (Blueprint $table) => $table->index('assignment_id'));
        }

        $forms = fn (string $having) => DB::table('appraisal_assignments as a')->leftJoin('appraisal_forms as f', fn ($join) => $join->on('f.assignment_id', '=', 'a.id')->whereNull('f.deleted_at'))
            ->whereNull('a.deleted_at')->groupBy('a.cycle_id')->havingRaw($having)->pluck('a.cycle_id');
        $assigned = $forms('COUNT(*) > 0');
        $finished = $forms("SUM(f.status = 'completed') > 0 AND SUM(f.status IS NULL OR f.status NOT IN ('completed', 'voided')) = 0");
        $cycles   = fn () => DB::table('appraisal_cycles')->whereNull('deleted_at')->where('status', '!=', 'cancelled');
        $cycles()->whereNotIn('id', $assigned)->update(['status' => 'planning']);
        $cycles()->whereIn('id', $finished)->update(['status' => 'completed']);
        $cycles()->whereIn('id', $assigned->diff($finished))->update(['status' => 'active']);
    }

    /** Trạng thái đã tính lại không cần quay về. Đã có phân công giao lại thì không dựng lại được chỉ mục cũ. */
    public function down(): void
    {
        Schema::table('appraisal_forms', fn (Blueprint $table) => $table->dropIndex(['assignment_id']));
        Schema::table('appraisal_assignments', function (Blueprint $table) {
            $table->unique(self::COLUMNS, 'appraisal_assignments_unique');
            $table->dropUnique('appraisal_assignments_current_unique');
            $table->dropColumn('is_current');
        });
    }
};
