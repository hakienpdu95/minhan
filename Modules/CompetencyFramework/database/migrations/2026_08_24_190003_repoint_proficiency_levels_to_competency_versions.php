<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('proficiency_levels', function (Blueprint $table) {
            $table->foreignUuid('competency_version_id')->nullable()->after('competency_id')
                ->constrained('competency_versions')->cascadeOnDelete();
        });

        $versionByCompetency = DB::table('competency_versions')
            ->where('version_number', '1.0')
            ->pluck('id', 'competency_id');

        foreach (DB::table('proficiency_levels')->get() as $level) {
            DB::table('proficiency_levels')
                ->where('id', $level->id)
                ->update(['competency_version_id' => $versionByCompetency[$level->competency_id] ?? null]);
        }

        Schema::table('proficiency_levels', function (Blueprint $table) {
            $table->foreignUuid('competency_version_id')->nullable(false)->change();
        });

        Schema::table('proficiency_levels', function (Blueprint $table) {
            $table->dropForeign(['competency_id']);
        });

        Schema::table('proficiency_levels', function (Blueprint $table) {
            $table->dropUnique(['competency_id', 'level_value']);
        });

        Schema::table('proficiency_levels', function (Blueprint $table) {
            $table->dropColumn('competency_id');
            $table->unique(['competency_version_id', 'level_value']);
        });
    }

    public function down(): void
    {
        Schema::table('proficiency_levels', function (Blueprint $table) {
            $table->dropForeign(['competency_version_id']);
            $table->dropColumn('competency_version_id');
        });
    }
};
