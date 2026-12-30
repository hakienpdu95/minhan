<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Hồ sơ vị trí ghi rõ khung đang theo, thay vì suy từ năng lực. Lưu mã khung, không lưu phiên bản: khung ra bản mới thì hồ sơ nháp theo bản mới. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('role_profiles', 'framework_code')) {
            Schema::table('role_profiles', fn (Blueprint $table) => $table->string('framework_code', 50)->nullable()->after('job_position_id')->comment('Mã khung năng lực hồ sơ đang theo'));
        }

        // Chỉ điền khi mọi năng lực của hồ sơ cùng chỉ về đúng một khung; mơ hồ thì để trống cho người dùng chọn.
        DB::table('role_profiles as p')->join('role_profile_competencies as r', 'r.role_profile_id', '=', 'p.id')->join('competency_versions as v', 'v.competency_id', '=', 'r.competency_id')
            ->join('framework_competencies as fc', 'fc.competency_version_id', '=', 'v.id')->join('competency_frameworks as f', 'f.id', '=', 'fc.framework_version_id')
            ->whereNull('p.framework_code')->whereNull('f.deleted_at')->groupBy('p.id')->havingRaw('COUNT(DISTINCT f.code) = 1')
            ->selectRaw('p.id, MIN(f.code) as code')->get()->groupBy('code')
            ->each(fn ($rows, $code) => $rows->pluck('id')->chunk(500)->each(fn ($ids) => DB::table('role_profiles')->whereIn('id', $ids)->update(['framework_code' => $code])));
    }

    public function down(): void
    {
        Schema::table('role_profiles', fn (Blueprint $table) => $table->dropColumn('framework_code'));
    }
};
